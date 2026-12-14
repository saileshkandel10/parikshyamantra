<?php
namespace App\Http\Controllers\Commerce;
use App\Domain\Finance\CartService;
use App\Domain\Finance\CatalogService;
use App\Domain\Finance\CheckoutService;
use App\Domain\Finance\EntitlementService;
use App\Domain\Finance\FinanceSettings;
use App\Domain\Finance\Gateways\EsewaGateway;
use App\Domain\Finance\Gateways\FonepayGateway;
use App\Domain\Finance\Gateways\KhaltiGateway;
use App\Domain\Finance\PaymentService;
use App\Domain\Finance\RefundService;
use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentProof;
use App\Models\ProductPackage;
use App\Models\StudentSubscriptionPlan;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;

class CommerceController extends Controller
{
    public function __construct(
        private CartService $cart, private CatalogService $catalog,
        private CheckoutService $checkout, private PaymentService $payments,
        private FinanceSettings $settings, private EntitlementService $entitlements,
        private RefundService $refunds,
    ) {}

    // ---------- Public catalogue ----------
    public function packages(Request $r)
    {
        $packages=ProductPackage::where('status','published')->with('items')->latest()->get()
            ->map(fn($p)=>$this->packageCard($r,$p))->values();
        $plans=StudentSubscriptionPlan::where('is_active',true)->orderBy('sort_order')->get()
            ->map(fn($p)=>['id'=>$p->id,'name_en'=>$p->name_en,'name_ne'=>$p->name_ne,
                'description_en'=>$p->description_en,'price'=>(float)$p->price,
                'duration_days'=>$p->duration_days,'features'=>$p->features])->values();
        return Inertia::render('Commerce/Packages',[
            'packages'=>$packages,'plans'=>$plans,
            'loggedIn'=>(bool)$r->user(),
            'cartCount'=>$r->user()?CartItem::where('user_id',$r->user()->id)->count():0,
        ]);
    }
    public function packageShow(Request $r,string $slug)
    {
        $p=ProductPackage::where('slug',$slug)->where('status','published')->with('items')->firstOrFail();
        return Inertia::render('Commerce/PackageShow',[
            'package'=>$this->packageCard($r,$p,true),'loggedIn'=>(bool)$r->user(),
        ]);
    }
    private function packageCard(Request $r,ProductPackage $p,bool $detail=false): array
    {
        $items=$p->items->map(function($i){
            $c=$this->catalog->resolve($i->item_type,$i->item_id);
            return ['type'=>$i->item_type,'id'=>$i->item_id,'title'=>$c['title']??ucfirst(str_replace('_',' ',$i->item_type))];
        })->values();
        return ['id'=>$p->id,'slug'=>$p->slug,'type'=>$p->type,'title_en'=>$p->title_en,'title_ne'=>$p->title_ne,
            'description_en'=>$p->description_en,'description_ne'=>$p->description_ne,
            'price'=>(float)$p->price,'compare_price'=>$p->compare_price?(float)$p->compare_price:null,
            'validity_days'=>$p->validity_days,'items'=>$items,
            'owned'=>$r->user()?$this->catalog->owned($r->user(),'package',$p->id):false];
    }

    // ---------- Cart ----------
    public function cartPage(Request $r)
    {
        $coupon=session('coupon_code');
        try { $totals=$this->cart->totals($r->user(),$coupon); }
        catch(RuntimeException $e){ session()->forget('coupon_code'); $coupon=null;
            $totals=$this->cart->totals($r->user()); }
        return Inertia::render('Commerce/Cart',[
            'lines'=>$totals['lines'],'subtotal'=>$totals['subtotal'],'discount'=>$totals['discount'],
            'tax'=>$totals['tax'],'taxPercent'=>$totals['tax_percent'],'total'=>$totals['total'],
            'currency'=>$totals['currency'],'couponCode'=>$coupon,
            'checkoutInfo'=>$this->settings->checkoutInfo(),
            'idempotencyKey'=>Str::uuid()->toString(),
        ]);
    }
    public function addToCart(Request $r)
    {
        $data=$r->validate(['type'=>'required|string','id'=>'required|integer',
            'organization_id'=>'nullable|integer']);
        try {
            $this->cart->add($r->user(),$data['type'],$data['id'],$data['organization_id']??null);
        } catch(RuntimeException $e){ return back()->with('error',$e->getMessage()); }
        return redirect()->route('student.cart')->with('success','Added to cart.');
    }
    public function removeFromCart(Request $r,CartItem $item)
    {
        abort_unless($item->user_id===$r->user()->id,404);
        $item->delete();
        return back()->with('success','Removed from cart.');
    }
    public function clearCart(Request $r)
    {
        CartItem::where('user_id',$r->user()->id)->delete();
        session()->forget('coupon_code');
        return back()->with('success','Cart cleared.');
    }
    public function applyCoupon(Request $r)
    {
        $data=$r->validate(['code'=>'required|string|max:50']);
        try {
            $this->cart->totals($r->user(),$data['code']);
            session(['coupon_code'=>strtoupper(trim($data['code']))]);
            return back()->with('success','Coupon applied.');
        } catch(RuntimeException $e){ return back()->with('error',$e->getMessage()); }
    }
    public function removeCoupon(Request $r)
    {
        session()->forget('coupon_code');
        return back()->with('success','Coupon removed.');
    }

    // ---------- Checkout ----------
    public function checkout(Request $r)
    {
        $data=$r->validate(['idempotency_key'=>'required|string|max:100',
            'method'=>'nullable|in:manual,esewa,khalti,fonepay']);
        try {
            $order=$this->checkout->checkout($r->user(),session('coupon_code'),
                $data['idempotency_key'],$data['method']??'manual');
        } catch(RuntimeException $e){ return back()->with('error',$e->getMessage()); }
        session()->forget('coupon_code');
        if ($order->status==='paid')
            return redirect()->route('student.orders.show',$order)->with('success','Order complete — access granted.');
        return redirect()->route('student.orders.show',$order)
            ->with('success','Order created. Complete payment to activate access.');
    }
    public function orderShow(Request $r,Order $order)
    {
        abort_unless($order->user_id===$r->user()->id || $r->user()->can('finance.view'),404);
        $order->load(['items','proofs','invoice','transactions']);
        return Inertia::render('Commerce/OrderShow',[
            'order'=>$this->orderArray($order),
            'checkoutInfo'=>$this->settings->checkoutInfo(),
            'isOwner'=>$order->user_id===$r->user()->id,
        ]);
    }
    public function orderArray(Order $order): array
    {
        return ['id'=>$order->id,'order_number'=>$order->order_number,'status'=>$order->status,
            'subtotal'=>(float)$order->subtotal,'discount'=>(float)$order->discount,
            'tax'=>(float)$order->tax,'total'=>(float)($order->total?:$order->amount),
            'currency'=>$order->currency,'payment_method'=>$order->payment_method,
            'paid_at'=>$order->paid_at?->format('d M Y, h:i A'),
            'created_at'=>$order->created_at?->format('d M Y, h:i A'),
            'items'=>$order->items->map(fn($i)=>['id'=>$i->id,'type'=>$i->item_type,'title'=>$i->title_snapshot,
                'price'=>(float)$i->price,'discount'=>(float)$i->discount,'tax'=>(float)$i->tax,
                'total'=>(float)$i->total,'fulfillment_status'=>$i->fulfillment_status,
                'refunded'=>(bool)$i->refunded_at])->values(),
            'proofs'=>$order->proofs->map(fn($p)=>['id'=>$p->id,'status'=>$p->status,
                'amount_claimed'=>(float)$p->amount_claimed,'reference'=>$p->reference,
                'notes'=>$p->notes,'created_at'=>$p->created_at?->format('d M Y, h:i A')])->values(),
            'invoice'=>$order->invoice?['id'=>$order->invoice->id,
                'invoice_number'=>$order->invoice->invoice_number,'status'=>$order->invoice->status]:null,
        ];
    }

    // ---------- Manual payment proof ----------
    public function uploadProof(Request $r,Order $order)
    {
        abort_unless($order->user_id===$r->user()->id,404);
        abort_if(in_array($order->status,['paid','cancelled','refunded'],true),422,'This order is closed.');
        $data=$r->validate(['proof'=>'required|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            'amount_claimed'=>'required|numeric|min:0','reference'=>'nullable|string|max:255']);
        $path=$r->file('proof')->store('payment-proofs/'.$order->id,'private');
        PaymentProof::create(['order_id'=>$order->id,'user_id'=>$r->user()->id,'file_path'=>$path,
            'amount_claimed'=>$data['amount_claimed'],'reference'=>$data['reference']??null,'status'=>'pending']);
        $this->payments->transition($order,'payment_submitted','user:'.$r->user()->id,
            ['amount_claimed'=>(float)$data['amount_claimed']]);
        return back()->with('success','Payment proof submitted. Our team will verify and activate your access.');
    }
    public function proofFile(Request $r,PaymentProof $proof)
    {
        abort_unless($proof->user_id===$r->user()->id || $r->user()->can('finance.verify') || $r->user()->can('finance.view'),403);
        abort_unless(Storage::disk('private')->exists($proof->file_path),404);
        return Storage::disk('private')->download($proof->file_path);
    }

    // ---------- Gateways ----------
    private function gateway(string $provider)
    {
        return match($provider){
            'esewa'=>app(EsewaGateway::class),'khalti'=>app(KhaltiGateway::class),
            'fonepay'=>app(FonepayGateway::class),default=>null};
    }
    public function gatewayInitiate(Request $r,Order $order,string $provider)
    {
        abort_unless($order->user_id===$r->user()->id,404);
        abort_if($order->status==='paid',422,'Order already paid.');
        if (!$this->settings->gatewayEnabled($provider))
            return back()->with('error',ucfirst($provider).' is not enabled yet. Please pay manually and upload proof.');
        try {
            $result=$this->gateway($provider)->initiate($order);
        } catch(\Throwable $e){ return back()->with('error',$e->getMessage()); }
        if (($result['type']??null)==='redirect') return redirect()->away($result['redirect']);
        // Signed form POST to provider (auto-submit page).
        return Inertia::render('Commerce/GatewayRedirect',[
            'url'=>$result['url'],'fields'=>$result['fields'],'provider'=>$provider]);
    }
    public function gatewayCallback(Request $r,string $provider)
    {
        $gateway=$this->gateway($provider);
        abort_unless($gateway,404);
        if (!$this->settings->gatewayEnabled($provider))
            return redirect()->route('student.orders')
                ->with('error',ucfirst($provider).' is not enabled. Payment was not processed.');
        $result=$gateway->verifyCallback($r);
        if (!$result['ok'])
            return redirect()->route('student.orders')->with('error',$result['message']);
        $order=Order::findOrFail($result['order_id']);
        try {
            $this->payments->markPaid($order,$provider,$result['provider_txn_id'],
                (float)$result['amount'],'gateway:'.$provider,$result['payload']);
        } catch(RuntimeException $e){
            return redirect()->route('student.orders')->with('error',$e->getMessage());
        }
        return redirect()->route('student.orders.show',$order)
            ->with('success','Payment verified — access granted.');
    }

    // ---------- Invoice / refunds / subscriptions ----------
    public function invoiceShow(Request $r,Invoice $invoice)
    {
        abort_unless($invoice->user_id===$r->user()->id || $r->user()->can('finance.view'),403);
        $invoice->load(['user:id,name,email','organization:id,name']);
        return Inertia::render('Commerce/InvoiceShow',['invoice'=>[
            'id'=>$invoice->id,'invoice_number'=>$invoice->invoice_number,'status'=>$invoice->status,
            'items'=>$invoice->items,'subtotal'=>(float)$invoice->subtotal,
            'discount'=>(float)$invoice->discount,'tax'=>(float)$invoice->tax,
            'total'=>(float)$invoice->total,'currency'=>$invoice->currency,
            'issued_at'=>$invoice->issued_at?->format('d M Y'),
            'paid_at'=>$invoice->paid_at?->format('d M Y'),
            'buyer'=>$invoice->user?->name,'buyer_email'=>$invoice->user?->email,
            'organization'=>$invoice->organization?->name,
        ]]);
    }
    public function requestRefund(Request $r,Order $order)
    {
        $data=$r->validate(['reason'=>'required|string|max:2000','order_item_id'=>'nullable|integer']);
        try {
            $this->refunds->request($r->user(),$order,$data['order_item_id']??null,$data['reason']);
        } catch(RuntimeException $e){ return back()->with('error',$e->getMessage()); }
        return back()->with('success','Refund requested. Our finance team will review it.');
    }
    public function subscriptions(Request $r)
    {
        $plans=StudentSubscriptionPlan::where('is_active',true)->orderBy('sort_order')->get()
            ->map(fn($p)=>['id'=>$p->id,'name_en'=>$p->name_en,'name_ne'=>$p->name_ne,
                'description_en'=>$p->description_en,'price'=>(float)$p->price,
                'duration_days'=>$p->duration_days,'features'=>$p->features])->values();
        $mine=UserSubscription::with('plan')->where('user_id',$r->user()->id)->latest()->get()
            ->map(fn($s)=>['id'=>$s->id,'plan'=>$s->plan?->name_en,'plan_id'=>$s->plan_id,
                'status'=>$s->isActiveNow()?'active':$s->status,
                'starts_at'=>$s->starts_at->format('d M Y'),'ends_at'=>$s->ends_at->format('d M Y'),
                'days_left'=>max(0,now()->diffInDays($s->ends_at,false))])->values();
        $orgs=$r->user()->activeOrganizations()->get()
            ->filter(fn($o)=>$r->user()->hasOrgPermission($o->id,'invoices.pay'))
            ->map(fn($o)=>['id'=>$o->id,'name'=>$o->name,'slug'=>$o->slug])->values();
        $instPlans=SubscriptionPlan::where('is_active',true)->orderBy('sort_order')->get()
            ->map(fn($p)=>['id'=>$p->id,'name_en'=>$p->name_en,'price'=>(float)$p->price,
                'duration_days'=>$p->duration_days,'student_limit'=>$p->student_limit,
                'teacher_limit'=>$p->teacher_limit])->values();
        return Inertia::render('Commerce/Subscriptions',[
            'plans'=>$plans,'mine'=>$mine,'organizations'=>$orgs,'institutionPlans'=>$instPlans]);
    }
}
