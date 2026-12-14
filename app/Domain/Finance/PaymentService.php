<?php
namespace App\Domain\Finance;
use App\Models\CartItem;
use App\Models\CouponRedemption;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentStatusLog;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use Illuminate\Support\Facades\DB;
use RuntimeException;
/**
 * Single entry point that turns an order PAID — manual verification or
 * server-verified gateway callback only. Idempotent: duplicate callbacks
 * never double-fulfill or double-ledger.
 */
class PaymentService
{
    public function __construct(private FulfillmentService $fulfillment) {}

    public function logStatus(Order $order,?string $from,string $to,string $actor,array $meta=[],?int $txnId=null): void
    {
        PaymentStatusLog::create(['order_id'=>$order->id,'payment_transaction_id'=>$txnId,
            'from_status'=>$from,'to_status'=>$to,'actor'=>$actor,'meta'=>$meta?:null]);
    }
    public function transition(Order $order,string $to,string $actor,array $meta=[]): Order
    {
        $from=$order->status;
        if ($from!==$to) {
            $order->forceFill(['status'=>$to])->save();
            $this->logStatus($order,$from,$to,$actor,$meta);
        }
        return $order;
    }
    /**
     * Mark paid after verified payment. $amount must equal order total.
     * Returns order; already-paid orders return unchanged (idempotent).
     */
    public function markPaid(Order $order,string $provider,?string $providerTxnId,float $amount,
        string $actor,?array $payload=null,?User $actorUser=null): Order
    {
        return DB::transaction(function() use ($order,$provider,$providerTxnId,$amount,$actor,$payload,$actorUser){
            $order=Order::lockForUpdate()->findOrFail($order->id);
            if ($order->status==='paid') return $order;
            if (in_array($order->status,['cancelled','refunded'],true))
                throw new RuntimeException('This order is closed and cannot be paid.');
            $total=round((float)($order->total ?: $order->amount),2);
            if (round($amount,2)!==$total)
                throw new RuntimeException("Payment amount {$amount} does not match order total {$total}.");
            $txn=null;
            if ($providerTxnId) {
                $txn=PaymentTransaction::firstOrCreate(
                    ['provider'=>$provider,'provider_txn_id'=>$providerTxnId],
                    ['order_id'=>$order->id,'amount'=>$amount,'currency'=>$order->currency,
                     'status'=>'verified','raw_payload'=>$this->redact($payload),
                     'idempotency_key'=>$provider.':'.$providerTxnId,'verified_at'=>now()]);
                if ($txn->order_id!==$order->id)
                    throw new RuntimeException('This transaction belongs to another order.');
                if ($txn->status!=='verified') $txn->update(['status'=>'verified','verified_at'=>now()]);
            } else {
                $txn=PaymentTransaction::create(['order_id'=>$order->id,'provider'=>$provider,
                    'provider_txn_id'=>null,'amount'=>$amount,'currency'=>$order->currency,
                    'status'=>'verified','raw_payload'=>$this->redact($payload),'verified_at'=>now()]);
            }
            $from=$order->status;
            $order->forceFill(['status'=>'paid','paid_at'=>$order->paid_at??now(),
                'payment_method'=>$provider])->save();
            $this->logStatus($order,$from,'paid',$actor,['provider'=>$provider,'txn'=>$providerTxnId],$txn->id);
            $this->fulfillment->fulfill($order);
            $this->issueInvoice($order);
            if ($order->coupon_id) {
                CouponRedemption::firstOrCreate(
                    ['coupon_id'=>$order->coupon_id,'order_id'=>$order->id],
                    ['user_id'=>$order->user_id,'discount'=>$order->discount]);
            }
            // Clear purchased cart lines.
            foreach($order->items as $item){
                CartItem::where('user_id',$order->user_id)
                    ->where('purchasable_type',$item->item_type)
                    ->where('purchasable_id',$item->item_id)->delete();
            }
            if ($order->user) app(\App\Domain\Communication\NotificationDispatcher::class)->send($order->user,'orders',null,
                \App\Mail\BrandedMail::orderPaid($order->user->name,$order->order_number,($order->currency??'NPR').' '.number_format((float)($order->total?:$order->amount),2)));
            $order->user?->notify(new MarketplaceNotification('Payment verified',
                "Order {$order->order_number} is paid. Your access is now active.",'/student/orders'));
            return $order->fresh(['items','invoice']);
        });
    }
    public function issueInvoice(Order $order): Invoice
    {
        $existing=Invoice::where('order_id',$order->id)->first();
        if ($existing) {
            if (!$order->invoice_id) $order->forceFill(['invoice_id'=>$existing->id])->save();
            return $existing;
        }
        $invoice=Invoice::create([
            'user_id'=>$order->user_id,'organization_id'=>$order->organization_id,
            'order_id'=>$order->id,
            'invoice_number'=>'INV-'.now()->format('Y').'-'.str_pad((string)$order->id,6,'0',STR_PAD_LEFT),
            'items'=>$order->items->map(fn($i)=>['title'=>$i->title_snapshot,'type'=>$i->item_type,
                'price'=>(float)$i->price,'discount'=>(float)$i->discount,'tax'=>(float)$i->tax,
                'total'=>(float)$i->total])->values()->all(),
            'subtotal'=>$order->subtotal,'discount'=>$order->discount,'tax'=>$order->tax,
            'total'=>$order->total ?: $order->amount,'currency'=>$order->currency,
            'status'=>'paid','issued_at'=>now(),'paid_at'=>$order->paid_at??now(),
        ]);
        $order->forceFill(['invoice_id'=>$invoice->id])->save();
        return $invoice;
    }
    private function redact(?array $payload): ?array
    {
        if (!$payload) return null;
        foreach($payload as $k=>$v){
            if (is_string($k) && preg_match('/secret|password|token|signature|key/i',$k)) $payload[$k]='[redacted]';
            elseif (is_array($v)) $payload[$k]=$this->redact($v);
        }
        return $payload;
    }
}
