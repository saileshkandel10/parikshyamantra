<?php
namespace App\Domain\Finance;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;
class CheckoutService
{
    public function __construct(private CartService $cart, private PaymentService $payments) {}
    /**
     * Create order from cart. Idempotency key: double submit returns the
     * same order. Free orders (total 0) fulfill immediately.
     */
    public function checkout(User $user,?string $couponCode,string $idempotencyKey,string $method='manual'): Order
    {
        $existing=Order::where('user_id',$user->id)->where('idempotency_key',$idempotencyKey)->first();
        if ($existing) return $existing->load('items');
        $totals=$this->cart->totals($user,$couponCode);
        if (empty($totals['lines'])) throw new RuntimeException('Your cart is empty.');
        return DB::transaction(function() use ($user,$totals,$idempotencyKey,$method){
            // Re-check inside transaction for concurrent double submit.
            $existing=Order::where('user_id',$user->id)->where('idempotency_key',$idempotencyKey)
                ->lockForUpdate()->first();
            if ($existing) return $existing->load('items');
            $orgId=collect($totals['lines'])->pluck('organization_id')->filter()->first();
            $first=$totals['lines'][0];
            $order=Order::create([
                'user_id'=>$user->id,'item_type'=>count($totals['lines'])===1?$first['type']:'cart',
                'item_id'=>count($totals['lines'])===1?$first['id']:0,
                'amount'=>$totals['total'],'subtotal'=>$totals['subtotal'],
                'discount'=>$totals['discount'],'tax'=>$totals['tax'],'total'=>$totals['total'],
                'currency'=>$totals['currency'],'status'=>'pending_payment',
                'payment_method'=>$method,'organization_id'=>$orgId,
                'coupon_id'=>$totals['coupon']?->id,'idempotency_key'=>$idempotencyKey,
                'meta'=>['coupon_code'=>$totals['coupon']?->code,'tax_percent'=>$totals['tax_percent']],
            ]);
            foreach($totals['lines'] as $l){
                OrderItem::create(['order_id'=>$order->id,'item_type'=>$l['type'],'item_id'=>$l['id'],
                    'title_snapshot'=>$l['title'],'price'=>$l['price'],'discount'=>$l['discount'],
                    'tax'=>$l['tax'],'total'=>$l['total'],'seller_teacher_id'=>$l['seller_teacher_id'],
                    'organization_id'=>$l['organization_id']]);
            }
            $this->payments->logStatus($order,null,'pending_payment','user:'.$user->id,['method'=>$method]);
            if ((float)$order->total<=0) {
                return $this->payments->markPaid($order,'free',null,0.0,'system');
            }
            return $order->load('items');
        });
    }
}
