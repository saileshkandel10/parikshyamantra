<?php
namespace App\Domain\Finance;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\OrderItem;
use App\Models\ProductPackage;
use App\Models\StudentSubscriptionPlan;
use App\Models\StudyMaterial;
use App\Models\SubscriptionPlan;
use App\Models\User;
/**
 * Resolves purchasable products across types:
 * course | exam_test | package | study_material |
 * student_subscription | institution_subscription
 */
class CatalogService
{
    public const TYPES=['course','exam_test','package','study_material','student_subscription','institution_subscription'];
    public function __construct(private EntitlementService $entitlements) {}

    /** @return ?array{model:mixed,title:string,price:float,seller_teacher_id:?int,organization_id:?int,purchasable:bool,reason:?string} */
    public function resolve(string $type, int $id, ?int $organizationId=null): ?array
    {
        switch($type){
            case 'course':
                $m=Course::find($id); if(!$m) return null;
                return $this->row($m,$m->title_en,(float)$m->price,
                    $m->owner_type==='teacher'?($m->owner_user_id??$m->teacher_id):null,
                    $m->organization_id,
                    $m->status==='published' && $m->access_type==='paid',
                    $m->status!=='published'?'Course is not published.':'Course is free — enroll directly.');
            case 'exam_test':
                $m=ExamTest::find($id); if(!$m) return null;
                return $this->row($m,$m->title_en,(float)$m->price,$m->created_by,$m->organization_id,
                    $m->status==='published' && $m->access_type==='paid' && $m->visibility!=='private',
                    $m->status!=='published'?'Test is not published.':'Test is free.');
            case 'package':
                $m=ProductPackage::find($id); if(!$m) return null;
                return $this->row($m,$m->title_en,(float)$m->price,
                    $m->created_by && !$m->organization_id ? $m->created_by : null,
                    $m->organization_id, $m->status==='published','Package is not published.');
            case 'study_material':
                $m=StudyMaterial::find($id); if(!$m) return null;
                // Materials carry no own price; sold via packages. Direct price 0.
                return $this->row($m,$m->title_en,0.0,$m->uploaded_by,null,false,
                    'Study materials are sold inside packages.');
            case 'student_subscription':
                $m=StudentSubscriptionPlan::find($id); if(!$m) return null;
                return $this->row($m,$m->name_en,(float)$m->price,null,null,(bool)$m->is_active,'Plan is not active.');
            case 'institution_subscription':
                $m=SubscriptionPlan::find($id); if(!$m) return null;
                return $this->row($m,$m->name_en.' (Institution)',(float)$m->price,null,$organizationId,
                    (bool)$m->is_active && $organizationId!==null,
                    $organizationId===null?'Choose an institution first.':'Plan is not active.');
        }
        return null;
    }
    private function row($model,string $title,float $price,?int $seller,?int $org,bool $ok,?string $reason): array
    {
        return ['model'=>$model,'title'=>$title,'price'=>round($price,2),
            'seller_teacher_id'=>$seller,'organization_id'=>$org,
            'purchasable'=>$ok,'reason'=>$ok?null:$reason];
    }
    /** Already owned => block duplicate purchase (subscriptions renew instead). */
    public function owned(User $user,string $type,int $id,?int $organizationId=null): bool
    {
        switch($type){
            case 'course':
                $c=Course::find($id); return $c && Enrollment::where('user_id',$user->id)
                    ->where('course_id',$id)->whereIn('status',['active','completed'])->exists();
            case 'exam_test':
                $t=ExamTest::find($id); return $t && $t->access_type==='paid'
                    && $this->entitlements->hasTestAccess($user,$t)
                    && !$this->entitlements->subscriptionFeature($user,'all_tests');
            case 'package':
                return OrderItem::where('item_type','package')->where('item_id',$id)
                    ->whereNull('refunded_at')
                    ->whereHas('order',fn($q)=>$q->where('user_id',$user->id)->where('status','paid'))
                    ->exists();
            case 'study_material':
                $m=StudyMaterial::find($id); return $m && $this->entitlements->hasMaterialAccess($user,$m);
            default:
                return false; // subscriptions: renewal extends, never "owned-blocked"
        }
    }
    public function couponAppliesTo(string $appliesTo,string $type): bool
    {
        if ($appliesTo==='all') return true;
        return match($appliesTo){
            'course'=>$type==='course',
            'test'=>$type==='exam_test',
            'package'=>$type==='package',
            'subscription'=>in_array($type,['student_subscription','institution_subscription'],true),
            default=>false,
        };
    }
}
