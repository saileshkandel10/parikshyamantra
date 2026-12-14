<?php
namespace App\Http\Controllers\Admin;
use App\Domain\Finance\FinanceSettings;
use App\Domain\Finance\PaymentService;
use App\Domain\Finance\RefundService;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\PackageItem;
use App\Models\PaymentProof;
use App\Models\PaymentTransaction;
use App\Models\ProductPackage;
use App\Models\RefundRequest;
use App\Models\StudentSubscriptionPlan;
use App\Notifications\MarketplaceNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;

class FinanceController extends Controller
{
    public function __construct(private PaymentService $payments, private RefundService $refunds,
        private FinanceSettings $settings) {}

    private function guard(Request $r,string $perm): void { abort_unless($r->user()->can($perm),403); }

    public function dashboard(Request $r)
    {
        $this->guard($r,'finance.view');
        $paid=Order::where('status','paid');
        $stats=[
            'revenue_today'=>(float)(clone $paid)->whereDate('paid_at',today())->sum('total'),
            'revenue_month'=>(float)(clone $paid)->whereBetween('paid_at',[now()->startOfMonth(),now()->endOfMonth()])->sum('total'),
            'revenue_total'=>(float)(clone $paid)->sum('total'),
            'orders_by_status'=>Order::select('status',DB::raw('count(*) c'))->groupBy('status')
                ->pluck('c','status'),
            'pending_proofs'=>PaymentProof::where('status','pending')->count(),
            'pending_refunds'=>RefundRequest::where('status','requested')->count(),
            'pending_payouts'=>\App\Models\PayoutRequest::whereIn('status',['requested','approved'])->count(),
        ];
        $topProducts=DB::table('order_items')->join('orders','orders.id','=','order_items.order_id')
            ->where('orders.status','paid')->select('order_items.title_snapshot',
                DB::raw('count(*) sales'),DB::raw('sum(order_items.total) revenue'))
            ->groupBy('order_items.title_snapshot')->orderByDesc('revenue')->limit(5)->get();
        $topTeachers=FinancialTransaction::where('type','teacher_earning')
            ->whereNotNull('beneficiary_user_id')
            ->select('beneficiary_user_id',DB::raw('sum(amount) total'))
            ->groupBy('beneficiary_user_id')->orderByDesc('total')->limit(5)
            ->with('beneficiary:id,name')->get()
            ->map(fn($t)=>['name'=>$t->beneficiary?->name,'total'=>(float)$t->total]);
        return Inertia::render('Admin/Finance/Dashboard',[
            'stats'=>$stats,'topProducts'=>$topProducts,'topTeachers'=>$topTeachers]);
    }

    public function orders(Request $r)
    {
        $this->guard($r,'finance.view');
        $orders=Order::with(['user:id,name,email','items'])
            ->when($r->status,fn($q)=>$q->where('status',$r->status))
            ->when($r->search,fn($q)=>$q->where('order_number','like','%'.$r->search.'%'))
            ->latest()->paginate(20)->withQueryString();
        $orders->getCollection()->transform(fn($o)=>[
            'id'=>$o->id,'order_number'=>$o->order_number,'buyer'=>$o->user?->name,
            'buyer_email'=>$o->user?->email,'status'=>$o->status,
            'total'=>(float)($o->total?:$o->amount),'currency'=>$o->currency,
            'items'=>$o->items->pluck('title_snapshot')->implode(', '),
            'payment_method'=>$o->payment_method,
            'created_at'=>$o->created_at?->format('d M Y, h:i A')]);
        return Inertia::render('Admin/Finance/Orders',['orders'=>$orders,
            'filters'=>$r->only(['status','search'])]);
    }
    public function orderShow(Request $r,Order $order)
    {
        $this->guard($r,'finance.view');
        $order->load(['user:id,name,email','items','proofs','invoice','transactions']);
        return Inertia::render('Admin/Finance/OrderShow',[
            'order'=>app(\App\Http\Controllers\Commerce\CommerceController::class)->orderArray($order),
            'buyer'=>$order->user?->only(['name','email']),
            'transactions'=>$order->transactions->map(fn($t)=>['id'=>$t->id,'provider'=>$t->provider,
                'provider_txn_id'=>$t->provider_txn_id,'amount'=>(float)$t->amount,'status'=>$t->status,
                'verified_at'=>$t->verified_at?->format('d M Y, h:i A')])->values(),
            'canVerify'=>$r->user()->can('finance.verify'),
            'canRefund'=>$r->user()->can('finance.refund'),
        ]);
    }

    // ---------- Manual proof verification ----------
    public function proofs(Request $r)
    {
        $this->guard($r,'finance.verify');
        $proofs=PaymentProof::with(['order:id,order_number,total,status','user:id,name,email'])
            ->where('status',$r->status??'pending')->latest()->paginate(20)->withQueryString();
        $proofs->getCollection()->transform(fn($p)=>['id'=>$p->id,'status'=>$p->status,
            'amount_claimed'=>(float)$p->amount_claimed,'reference'=>$p->reference,'notes'=>$p->notes,
            'order_id'=>$p->order_id,'order_number'=>$p->order?->order_number,
            'order_total'=>(float)$p->order?->total,'buyer'=>$p->user?->name,'buyer_email'=>$p->user?->email,
            'created_at'=>$p->created_at?->format('d M Y, h:i A')]);
        return Inertia::render('Admin/Finance/Proofs',['proofs'=>$proofs,'status'=>$r->status??'pending']);
    }
    public function approveProof(Request $r,PaymentProof $proof)
    {
        $this->guard($r,'finance.verify');
        abort_if($proof->status!=='pending',422,'Proof already reviewed.');
        $order=$proof->order;
        if (round((float)$proof->amount_claimed,2)!==round((float)$order->total,2))
            return back()->with('error','Claimed amount does not match order total. Reject and ask the buyer to pay the full amount or upload correct proof.');
        try {
            $this->payments->markPaid($order,'manual','proof-'.$proof->id,(float)$order->total,
                'admin:'.$r->user()->id,['proof_id'=>$proof->id,'reference'=>$proof->reference],$r->user());
        } catch(RuntimeException $e){ return back()->with('error',$e->getMessage()); }
        $proof->update(['status'=>'approved','reviewed_by'=>$r->user()->id,'reviewed_at'=>now()]);
        return back()->with('success','Payment verified — access granted and invoice issued.');
    }
    public function rejectProof(Request $r,PaymentProof $proof)
    {
        $this->guard($r,'finance.verify');
        abort_if($proof->status!=='pending',422,'Proof already reviewed.');
        $data=$r->validate(['notes'=>'required|string|max:1000']);
        $proof->update(['status'=>'rejected','reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),
            'notes'=>$data['notes']]);
        $order=$proof->order;
        if ($order->status==='payment_submitted')
            $this->payments->transition($order,'pending_payment','admin:'.$r->user()->id,['proof_rejected'=>$proof->id]);
        if ($proof->user) app(\App\Domain\Communication\NotificationDispatcher::class)->send($proof->user,'orders',null,
            \App\Mail\BrandedMail::proofRejected($proof->user->name,$order->order_number,$data['notes']));
        $proof->user?->notify(new MarketplaceNotification('Payment proof rejected',
            "Your proof for order {$order->order_number} was rejected: {$data['notes']} Please upload a correct proof.",
            '/student/orders/'.$order->id));
        return back()->with('success','Proof rejected. Buyer can re-upload.');
    }

    // ---------- Refunds ----------
    public function refunds(Request $r)
    {
        $this->guard($r,'finance.view');
        $rows=RefundRequest::with(['order:id,order_number','user:id,name,email','item:id,title_snapshot'])
            ->latest()->paginate(20);
        $rows->getCollection()->transform(fn($x)=>['id'=>$x->id,'status'=>$x->status,
            'amount'=>(float)$x->amount,'reason'=>$x->reason,'order_id'=>$x->order_id,
            'order_number'=>$x->order?->order_number,'buyer'=>$x->user?->name,
            'item'=>$x->item?->title_snapshot,'notes'=>$x->notes,
            'created_at'=>$x->created_at?->format('d M Y')]);
        return Inertia::render('Admin/Finance/Refunds',['refunds'=>$rows,
            'canRefund'=>$r->user()->can('finance.refund')]);
    }
    public function processRefund(Request $r,RefundRequest $refund)
    {
        $this->guard($r,'finance.refund');
        $data=$r->validate(['provider_refund_id'=>'nullable|string|max:255']);
        try { $this->refunds->process($refund,$r->user(),$data['provider_refund_id']??null); }
        catch(RuntimeException $e){ return back()->with('error',$e->getMessage()); }
        return back()->with('success','Refund processed. Access revoked and ledger reversed.');
    }
    public function rejectRefund(Request $r,RefundRequest $refund)
    {
        $this->guard($r,'finance.refund');
        abort_if($refund->status!=='requested',422,'Refund already decided.');
        $data=$r->validate(['notes'=>'required|string|max:1000']);
        $refund->update(['status'=>'rejected','reviewed_by'=>$r->user()->id,'notes'=>$data['notes']]);
        $refund->user?->notify(new MarketplaceNotification('Refund request rejected',
            $data['notes'],'/student/orders/'.$refund->order_id));
        return back()->with('success','Refund rejected.');
    }

    // ---------- Transactions / ledger / reports ----------
    public function transactions(Request $r)
    {
        $this->guard($r,'finance.view');
        $rows=PaymentTransaction::with('order:id,order_number')
            ->when($r->provider,fn($q)=>$q->where('provider',$r->provider))
            ->latest()->paginate(25)->withQueryString();
        $rows->getCollection()->transform(fn($t)=>['id'=>$t->id,'provider'=>$t->provider,
            'provider_txn_id'=>$t->provider_txn_id,'amount'=>(float)$t->amount,'status'=>$t->status,
            'order_number'=>$t->order?->order_number,'order_id'=>$t->order_id,
            'verified_at'=>$t->verified_at?->format('d M Y, h:i A'),
            'created_at'=>$t->created_at?->format('d M Y, h:i A')]);
        return Inertia::render('Admin/Finance/Transactions',['transactions'=>$rows]);
    }
    public function ledger(Request $r)
    {
        $this->guard($r,'finance.view');
        $q=FinancialTransaction::with(['beneficiary:id,name'])
            ->when($r->type,fn($x)=>$x->where('type',$r->type))
            ->when($r->teacher_id,fn($x)=>$x->where('beneficiary_user_id',$r->teacher_id))
            ->when($r->from,fn($x)=>$x->whereDate('created_at','>=',$r->from))
            ->when($r->to,fn($x)=>$x->whereDate('created_at','<=',$r->to));
        if ($r->boolean('export')) {
            abort_unless($r->user()->can('finance.reports'),403);
            return $this->csv('ledger.csv',['id','type','beneficiary','amount','gross','reference','order_id','created_at'],
                $q->latest()->get()->map(fn($t)=>[$t->id,$t->type,$t->beneficiary?->name??'Platform',
                    $t->amount,$t->gross_amount,$t->reference,$t->order_id,$t->created_at]));
        }
        $rows=$q->latest()->paginate(30)->withQueryString();
        $rows->getCollection()->transform(fn($t)=>['id'=>$t->id,'type'=>$t->type,
            'beneficiary'=>$t->beneficiary?->name,'amount'=>(float)$t->amount,
            'gross'=>(float)$t->gross_amount,'reference'=>$t->reference,'order_id'=>$t->order_id,
            'created_at'=>$t->created_at?->format('d M Y, h:i A')]);
        return Inertia::render('Admin/Finance/Ledger',['rows'=>$rows,'filters'=>$r->only(['type','from','to'])]);
    }
    public function reports(Request $r)
    {
        $this->guard($r,'finance.reports');
        $byDay=Order::where('status','paid')->where('paid_at','>=',now()->subDays(30))
            ->select(DB::raw('DATE(paid_at) day'),DB::raw('count(*) orders'),DB::raw('sum(total) revenue'))
            ->groupBy('day')->orderBy('day')->get();
        $byType=DB::table('order_items')->join('orders','orders.id','=','order_items.order_id')
            ->where('orders.status','paid')->select('order_items.item_type',
                DB::raw('count(*) sales'),DB::raw('sum(order_items.total) revenue'))
            ->groupBy('order_items.item_type')->get();
        $byTeacher=FinancialTransaction::where('type','teacher_earning')->whereNotNull('beneficiary_user_id')
            ->select('beneficiary_user_id',DB::raw('sum(amount) total'))
            ->groupBy('beneficiary_user_id')->orderByDesc('total')->limit(10)
            ->with('beneficiary:id,name')->get()
            ->map(fn($t)=>['name'=>$t->beneficiary?->name,'total'=>(float)$t->total]);
        $byCoupon=DB::table('coupon_redemptions')->join('coupons','coupons.id','=','coupon_redemptions.coupon_id')
            ->select('coupons.code',DB::raw('count(*) uses'),DB::raw('sum(coupon_redemptions.discount) discount'))
            ->groupBy('coupons.code')->get();
        if ($r->boolean('export')) {
            return $this->csv('revenue-by-day.csv',['day','orders','revenue'],
                $byDay->map(fn($x)=>[$x->day,$x->orders,$x->revenue]));
        }
        return Inertia::render('Admin/Finance/Reports',[
            'byDay'=>$byDay,'byType'=>$byType,'byTeacher'=>$byTeacher,'byCoupon'=>$byCoupon]);
    }
    private function csv(string $name,array $head,$rows)
    {
        $out="\xEF\xBB\xBF".implode(',',$head)."\n";
        foreach($rows as $row) $out.=implode(',',array_map(
            fn($v)=>'"'.str_replace('"','""',(string)$v).'"',$row))."\n";
        return response($out,200,['Content-Type'=>'text/csv; charset=UTF-8',
            'Content-Disposition'=>'attachment; filename="'.$name.'"']);
    }

    // ---------- Coupons / packages / student plans / settings ----------
    public function coupons(Request $r)
    {
        $this->guard($r,'finance.manage');
        return Inertia::render('Admin/Finance/Coupons',['coupons'=>Coupon::withCount('redemptions')
            ->latest()->get()->map(fn($c)=>['id'=>$c->id,'code'=>$c->code,'type'=>$c->type,
                'value'=>(float)$c->value,'min_amount'=>$c->min_amount?(float)$c->min_amount:null,
                'max_discount'=>$c->max_discount?(float)$c->max_discount:null,
                'applies_to'=>$c->applies_to,'is_active'=>(bool)$c->is_active,
                'usage_limit'=>$c->usage_limit,'per_user_limit'=>$c->per_user_limit,
                'expires_at'=>$c->expires_at?->format('Y-m-d'),'redemptions_count'=>$c->redemptions_count])]);
    }
    public function storeCoupon(Request $r)
    {
        $this->guard($r,'finance.manage');
        $d=$r->validate(['code'=>'required|string|max:50|unique:coupons,code',
            'type'=>'required|in:percent,fixed','value'=>'required|numeric|min:0',
            'min_amount'=>'nullable|numeric|min:0','max_discount'=>'nullable|numeric|min:0',
            'starts_at'=>'nullable|date','expires_at'=>'nullable|date',
            'usage_limit'=>'nullable|integer|min:1','per_user_limit'=>'nullable|integer|min:1',
            'applies_to'=>'required|in:all,course,test,package,subscription']);
        $d['code']=strtoupper(trim($d['code'])); $d['is_active']=true;
        Coupon::create($d);
        return back()->with('success','Coupon created.');
    }
    public function toggleCoupon(Request $r,Coupon $coupon)
    {
        $this->guard($r,'finance.manage');
        $coupon->update(['is_active'=>!$coupon->is_active]);
        return back()->with('success','Coupon updated.');
    }
    public function packages(Request $r)
    {
        $this->guard($r,'finance.manage');
        $packages=ProductPackage::with('items')->latest()->get()->map(fn($p)=>[
            'id'=>$p->id,'type'=>$p->type,'title_en'=>$p->title_en,'title_ne'=>$p->title_ne,
            'slug'=>$p->slug,'price'=>(float)$p->price,'status'=>$p->status,
            'validity_days'=>$p->validity_days,'created_by'=>$p->created_by,
            'items'=>$p->items->map(fn($i)=>['type'=>$i->item_type,'id'=>$i->item_id])->values()]);
        $courses=\App\Models\Course::where('status','published')->get(['id','title_en']);
        $tests=\App\Models\ExamTest::where('status','published')->get(['id','title_en']);
        $materials=\App\Models\StudyMaterial::where('status','published')->get(['id','title_en']);
        return Inertia::render('Admin/Finance/Packages',[
            'packages'=>$packages,'courses'=>$courses,'tests'=>$tests,'materials'=>$materials]);
    }
    public function storePackage(Request $r)
    {
        $this->guard($r,'finance.manage');
        $d=$r->validate(['type'=>'required|in:test_package,material_package,course_package',
            'title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255',
            'description_en'=>'nullable|string','price'=>'required|numeric|min:0',
            'compare_price'=>'nullable|numeric|min:0','validity_days'=>'nullable|integer|min:1',
            'status'=>'required|in:draft,published,archived',
            'items'=>'nullable|array','items.*.type'=>'in:course,exam_test,study_material',
            'items.*.id'=>'integer']);
        $pkg=ProductPackage::create([...collect($d)->except('items')->all(),
            'slug'=>Str::slug($d['title_en']).'-'.Str::lower(Str::random(5)),
            'created_by'=>$r->user()->id]);
        foreach($d['items']??[] as $i=>$item)
            PackageItem::create(['package_id'=>$pkg->id,'item_type'=>$item['type'],
                'item_id'=>$item['id'],'sort_order'=>$i]);
        return back()->with('success','Package created.');
    }
    public function updatePackageStatus(Request $r,ProductPackage $package)
    {
        $this->guard($r,'finance.manage');
        $d=$r->validate(['status'=>'required|in:draft,published,archived']);
        $package->update($d);
        return back()->with('success','Package status updated.');
    }
    public function studentPlans(Request $r)
    {
        $this->guard($r,'finance.manage');
        return Inertia::render('Admin/Finance/StudentPlans',['plans'=>StudentSubscriptionPlan::orderBy('sort_order')
            ->get()->map(fn($p)=>['id'=>$p->id,'name_en'=>$p->name_en,'name_ne'=>$p->name_ne,
                'price'=>(float)$p->price,'duration_days'=>$p->duration_days,'features'=>$p->features,
                'is_active'=>(bool)$p->is_active,'description_en'=>$p->description_en])]);
    }
    public function storeStudentPlan(Request $r)
    {
        $this->guard($r,'finance.manage');
        $d=$r->validate(['name_en'=>'required|string|max:255','name_ne'=>'required|string|max:255',
            'description_en'=>'nullable|string','price'=>'required|numeric|min:0',
            'duration_days'=>'required|integer|min:1',
            'all_courses'=>'nullable|boolean','all_tests'=>'nullable|boolean','all_materials'=>'nullable|boolean']);
        StudentSubscriptionPlan::create([
            'name_en'=>$d['name_en'],'name_ne'=>$d['name_ne'],'description_en'=>$d['description_en']??null,
            'slug'=>Str::slug($d['name_en']).'-'.Str::lower(Str::random(5)),
            'price'=>$d['price'],'duration_days'=>$d['duration_days'],'is_active'=>true,
            'features'=>['all_courses'=>(bool)($d['all_courses']??false),
                'all_tests'=>(bool)($d['all_tests']??false),
                'all_materials'=>(bool)($d['all_materials']??false)]]);
        return back()->with('success','Student subscription plan created.');
    }
    public function toggleStudentPlan(Request $r,StudentSubscriptionPlan $plan)
    {
        $this->guard($r,'finance.manage');
        $plan->update(['is_active'=>!$plan->is_active]);
        return back()->with('success','Plan updated.');
    }
    public function settingsPage(Request $r)
    {
        $this->guard($r,'finance.settings');
        return Inertia::render('Admin/Finance/Settings',[
            'settings'=>$this->settings->all(),
            'gatewayStatus'=>[
                'esewa'=>['enabled'=>$this->settings->gatewayEnabled('esewa'),
                    'configured'=>!empty(config('payments.esewa.product_code')) && !empty(config('payments.esewa.secret'))],
                'khalti'=>['enabled'=>$this->settings->gatewayEnabled('khalti'),
                    'configured'=>!empty(config('payments.khalti.secret'))],
                'fonepay'=>['enabled'=>$this->settings->gatewayEnabled('fonepay'),
                    'configured'=>!empty(config('payments.fonepay.merchant_code'))],
            ]]);
    }
    public function updateSettings(Request $r)
    {
        $this->guard($r,'finance.settings');
        $d=$r->validate(['bank_name'=>'nullable|string|max:255','account_name'=>'nullable|string|max:255',
            'account_number'=>'nullable|string|max:100','branch'=>'nullable|string|max:255',
            'esewa_id'=>'nullable|string|max:100','khalti_id'=>'nullable|string|max:100',
            'instructions_en'=>'nullable|string|max:3000','instructions_ne'=>'nullable|string|max:3000',
            'tax_percent'=>'nullable|numeric|min:0|max:100','currency'=>'nullable|string|size:3',
            'gateway_esewa_enabled'=>'nullable|boolean','gateway_khalti_enabled'=>'nullable|boolean',
            'gateway_fonepay_enabled'=>'nullable|boolean']);
        foreach(['gateway_esewa_enabled','gateway_khalti_enabled','gateway_fonepay_enabled'] as $k)
            $d[$k]=!empty($d[$k])?'1':'0';
        $this->settings->setMany(array_filter($d,fn($v)=>$v!==null));
        return back()->with('success','Finance settings saved. Gateways also need merchant credentials in server environment.');
    }
}
