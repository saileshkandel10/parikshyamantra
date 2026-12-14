<?php
namespace App\Domain\Finance;
use App\Domain\LMS\CourseProgressService;
use App\Domain\Marketplace\CommissionService;
use App\Models\CommissionRule;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\FinancialTransaction;
use App\Models\InstitutionInvoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrganizationSubscription;
use App\Models\ProductPackage;
use App\Models\StudentSubscriptionPlan;
use App\Models\SubscriptionPlan;
use App\Models\UserMaterialAccess;
use App\Models\UserSubscription;
use App\Models\UserTestAccess;
use Illuminate\Support\Str;
/**
 * Grants access + writes immutable ledger splits per order item.
 * Idempotent: fulfilled items and existing ledger references are skipped.
 */
class FulfillmentService
{
    public function __construct(private CommissionService $commission, private CourseProgressService $progress) {}

    public function fulfill(Order $order): void
    {
        foreach ($order->items()->orderBy('id')->get() as $item) {
            if ($item->fulfillment_status==='fulfilled' || $item->refunded_at) continue;
            $this->grant($order,$item);
            $this->ledger($order,$item);
            $item->forceFill(['fulfillment_status'=>'fulfilled','fulfilled_at'=>now()])->save();
        }
    }
    private function grant(Order $order, OrderItem $item): void
    {
        $user=$order->user;
        switch($item->item_type){
            case 'course':
                $course=Course::find($item->item_id); if($course) $this->enroll($user->id,$course,'order'); break;
            case 'exam_test':
                $this->grantTest($user->id,$item->item_id,'order',$item->id,null); break;
            case 'study_material':
                $this->grantMaterial($user->id,$item->item_id,'order',$item->id,null); break;
            case 'package':
                $pkg=ProductPackage::with('items')->find($item->item_id); if(!$pkg) break;
                $expires=$pkg->validity_days?now()->addDays($pkg->validity_days):null;
                foreach($pkg->items as $pi){
                    if($pi->item_type==='course'){ $c=Course::find($pi->item_id); if($c) $this->enroll($user->id,$c,'package'); }
                    elseif($pi->item_type==='exam_test') $this->grantTest($user->id,$pi->item_id,'package',$item->id,$expires);
                    elseif($pi->item_type==='study_material') $this->grantMaterial($user->id,$pi->item_id,'package',$item->id,$expires);
                } break;
            case 'student_subscription':
                $plan=StudentSubscriptionPlan::find($item->item_id); if(!$plan) break;
                $current=UserSubscription::where('user_id',$user->id)->where('plan_id',$plan->id)
                    ->where('status','active')->where('ends_at','>',now())->latest('ends_at')->first();
                if($current){ // renewal extends from current end
                    $current->update(['ends_at'=>$current->ends_at->copy()->addDays($plan->duration_days),'order_id'=>$order->id]);
                } else {
                    UserSubscription::create(['user_id'=>$user->id,'plan_id'=>$plan->id,'status'=>'active',
                        'starts_at'=>now(),'ends_at'=>now()->addDays($plan->duration_days),'order_id'=>$order->id]);
                } break;
            case 'institution_subscription':
                $plan=SubscriptionPlan::find($item->item_id); $orgId=$item->organization_id??$order->organization_id;
                if(!$plan||!$orgId) break;
                $current=OrganizationSubscription::where('organization_id',$orgId)
                    ->where('subscription_plan_id',$plan->id)->whereIn('status',['trial','active'])
                    ->where('ends_at','>',now())->latest('ends_at')->first();
                if($current){
                    $current->update(['status'=>'active','ends_at'=>$current->ends_at->copy()->addDays($plan->duration_days)]);
                    $sub=$current;
                } else {
                    OrganizationSubscription::where('organization_id',$orgId)
                        ->whereIn('status',['trial','active'])->update(['status'=>'cancelled']);
                    $sub=OrganizationSubscription::create(['organization_id'=>$orgId,
                        'subscription_plan_id'=>$plan->id,'status'=>'active','starts_at'=>now(),
                        'ends_at'=>now()->addDays($plan->duration_days)]);
                }
                // Compatibility: mirror into institution_invoices as paid.
                InstitutionInvoice::firstOrCreate(
                    ['invoice_number'=>'PM-ORD-'.$order->id.'-'.$item->id],
                    ['organization_id'=>$orgId,'organization_subscription_id'=>$sub->id,
                     'subscription_plan_id'=>$plan->id,
                     'items'=>[['description'=>$item->title_snapshot,'amount'=>(float)$item->total]],
                     'subtotal'=>$item->price,'tax_percent'=>0,'tax_amount'=>$item->tax,
                     'total'=>$item->total,'currency'=>$order->currency,'status'=>'paid',
                     'issued_at'=>now(),'due_at'=>now(),'paid_at'=>now(),
                     'payment_method'=>$order->payment_method,'payment_reference'=>$order->order_number,
                     'created_by'=>$user->id]);
                break;
        }
    }
    private function enroll(int $userId, Course $course, string $source): void
    {
        $e=Enrollment::where('user_id',$userId)->where('course_id',$course->id)->first();
        if($e){ if($e->status==='cancelled') $e->update(['status'=>'active','enrolled_at'=>now(),'source'=>$source]); }
        else {
            $user=\App\Models\User::find($userId);
            if($user) $this->progress->enroll($user,$course,$source);
        }
    }
    private function grantTest(int $userId,int $testId,string $source,int $orderItemId,$expires): void
    {
        $existing=UserTestAccess::where('user_id',$userId)->where('exam_test_id',$testId)
            ->where('order_item_id',$orderItemId)->first();
        if(!$existing) UserTestAccess::create(['user_id'=>$userId,'exam_test_id'=>$testId,
            'source'=>$source,'order_item_id'=>$orderItemId,'expires_at'=>$expires]);
    }
    private function grantMaterial(int $userId,int $materialId,string $source,int $orderItemId,$expires): void
    {
        $existing=UserMaterialAccess::where('user_id',$userId)->where('study_material_id',$materialId)
            ->where('order_item_id',$orderItemId)->first();
        if(!$existing) UserMaterialAccess::create(['user_id'=>$userId,'study_material_id'=>$materialId,
            'source'=>$source,'order_item_id'=>$orderItemId,'expires_at'=>$expires]);
    }
    /** Ledger: sale + platform commission + teacher splits, per item. */
    private function ledger(Order $order, OrderItem $item): void
    {
        $gross=round((float)$item->total,2);
        if ($gross<=0) return;
        // Legacy orders already ledgered by EarningsService (sale-order-{id}).
        if (FinancialTransaction::where('reference','sale-order-'.$order->id)->exists()
            && $order->items()->count()===1) return;
        if (FinancialTransaction::where('reference','sale-item-'.$item->id)->exists()) return;
        $availableAt=now()->addDays((int)config('marketplace.refund_window_days',7));
        $courseId=$item->item_type==='course'?$item->item_id:null;
        [$platformAmount,$splits,$snapshot]=$this->splits($item,$gross);
        $base=['course_id'=>$courseId,'order_id'=>$order->id,'gross_amount'=>$gross,
            'currency'=>$order->currency,'status'=>'pending','available_at'=>$availableAt,
            'rule_snapshot'=>$snapshot,'meta'=>['order_item_id'=>$item->id,'item_type'=>$item->item_type,'item_id'=>$item->item_id]];
        FinancialTransaction::create([...$base,'type'=>'sale','beneficiary_user_id'=>null,
            'amount'=>$gross,'reference'=>'sale-item-'.$item->id]);
        FinancialTransaction::create([...$base,'type'=>'platform_commission','beneficiary_user_id'=>null,
            'amount'=>$platformAmount,'reference'=>'commission-item-'.$item->id]);
        foreach($splits as $row){
            FinancialTransaction::create([...$base,'type'=>$row['type'],
                'beneficiary_user_id'=>$row['user_id'],'amount'=>$row['amount'],
                'reference'=>$row['type'].'-item-'.$item->id.'-user-'.$row['user_id'],
                'meta'=>[...$base['meta'],'instructor_role'=>$row['role']??'seller']]);
        }
    }
    private function splits(OrderItem $item,float $gross): array
    {
        if ($item->item_type==='course') {
            $course=Course::find($item->item_id);
            if ($course) {
                $s=$this->commission->split($course,$gross);
                return [$s['platform_amount'],$s['splits'],
                    ['rule_id'=>$s['rule']?->id,'rule_scope'=>$s['rule']?->scope,
                     'platform_percent'=>$s['platform_percent'],'assistant_percent'=>$s['assistant_percent'],'splits'=>$s['splits']]];
            }
        }
        $seller=$item->seller_teacher_id;
        if (!$seller || $seller===$item->order->user_id) {
            return [$gross,[],['platform_percent'=>100,'splits'=>[]]];
        }
        $rule=CommissionRule::where('is_active',true)
            ->where(fn($q)=>$q->where(fn($x)=>$x->where('scope','teacher')->where('teacher_user_id',$seller))
                ->orWhere('scope','platform'))->latest('id')->get()
            ->filter(fn($r)=>$r->appliesOn());
        $rule=$rule->firstWhere('scope','teacher')??$rule->firstWhere('scope','platform');
        $percent=$rule?(float)$rule->platform_share_percent:30.0;
        $platform=round($gross*$percent/100,2);
        $teacher=round($gross-$platform,2);
        $splits=[['user_id'=>$seller,'role'=>'seller','type'=>'teacher_earning','percent'=>round(100-$percent,2),'amount'=>$teacher]];
        return [$platform,$splits,['rule_id'=>$rule?->id,'rule_scope'=>$rule?->scope,'platform_percent'=>$percent,'splits'=>$splits]];
    }
    /** Revoke access for one refunded item. */
    public function revoke(Order $order, OrderItem $item): void
    {
        switch($item->item_type){
            case 'course':
                Enrollment::where('user_id',$order->user_id)->where('course_id',$item->item_id)
                    ->update(['status'=>'cancelled']); break;
            case 'exam_test':
                UserTestAccess::where('order_item_id',$item->id)->whereNull('revoked_at')
                    ->update(['revoked_at'=>now()]); break;
            case 'study_material':
                UserMaterialAccess::where('order_item_id',$item->id)->whereNull('revoked_at')
                    ->update(['revoked_at'=>now()]); break;
            case 'package':
                UserTestAccess::where('order_item_id',$item->id)->whereNull('revoked_at')->update(['revoked_at'=>now()]);
                UserMaterialAccess::where('order_item_id',$item->id)->whereNull('revoked_at')->update(['revoked_at'=>now()]);
                $pkg=ProductPackage::with('items')->find($item->item_id);
                if($pkg) foreach($pkg->items->where('item_type','course') as $pi)
                    Enrollment::where('user_id',$order->user_id)->where('course_id',$pi->item_id)
                        ->where('source','package')->update(['status'=>'cancelled']);
                break;
            case 'student_subscription':
                UserSubscription::where('order_id',$order->id)->where('plan_id',$item->item_id)
                    ->update(['status'=>'cancelled']); break;
            case 'institution_subscription':
                $orgId=$item->organization_id??$order->organization_id;
                if($orgId) OrganizationSubscription::where('organization_id',$orgId)
                    ->where('subscription_plan_id',$item->item_id)->whereIn('status',['trial','active'])
                    ->update(['status'=>'cancelled']);
                break;
        }
        $item->forceFill(['fulfillment_status'=>'refunded','refunded_at'=>now()])->save();
    }
}
