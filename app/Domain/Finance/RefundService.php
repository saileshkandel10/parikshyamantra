<?php
namespace App\Domain\Finance;
use App\Models\FinancialTransaction;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use Illuminate\Support\Facades\DB;
use RuntimeException;
/** Refunds: revoke access + immutable ledger reversals. Idempotent. */
class RefundService
{
    public function __construct(private FulfillmentService $fulfillment, private PaymentService $payments) {}

    public function request(User $user,Order $order,?int $orderItemId,string $reason): RefundRequest
    {
        if ($order->user_id!==$user->id) throw new RuntimeException('Order not found.');
        if (!in_array($order->status,['paid','partially_refunded'],true))
            throw new RuntimeException('Only paid orders can be refunded.');
        $amount=(float)$order->total;
        if ($orderItemId) {
            $item=$order->items()->find($orderItemId);
            if (!$item) throw new RuntimeException('Order item not found.');
            if ($item->refunded_at) throw new RuntimeException('This item was already refunded.');
            $amount=(float)$item->total;
        }
        return RefundRequest::create(['order_id'=>$order->id,'user_id'=>$user->id,
            'order_item_id'=>$orderItemId,'reason'=>$reason,'amount'=>$amount,'status'=>'requested']);
    }
    public function process(RefundRequest $refund,User $actor,?string $providerRefundId=null): RefundRequest
    {
        return DB::transaction(function() use ($refund,$actor,$providerRefundId){
            $refund=RefundRequest::lockForUpdate()->findOrFail($refund->id);
            if ($refund->status==='processed') return $refund;
            $order=Order::lockForUpdate()->findOrFail($refund->order_id);
            $items=$refund->order_item_id
                ? $order->items()->where('id',$refund->order_item_id)->get()
                : $order->items()->whereNull('refunded_at')->get();
            foreach($items as $item){
                $this->reverseLedger($order,$item->id);
                $this->fulfillment->revoke($order,$item);
            }
            if (!$refund->order_item_id) $this->reverseLegacyLedger($order);
            $remaining=$order->items()->whereNull('refunded_at')->count();
            $newStatus=$remaining===0?'refunded':'partially_refunded';
            $from=$order->status;
            $order->forceFill(['status'=>$newStatus])->save();
            $this->payments->logStatus($order,$from,$newStatus,'admin:'.$actor->id,
                ['refund_id'=>$refund->id,'amount'=>(float)$refund->amount]);
            Invoice::where('order_id',$order->id)->update([
                'status'=>$newStatus==='refunded'?'refunded':'paid']);
            $refund->update(['status'=>'processed','reviewed_by'=>$actor->id,
                'processed_at'=>now(),'provider_refund_id'=>$providerRefundId]);
            $order->user?->notify(new MarketplaceNotification('Refund processed',
                "Refund of NPR {$refund->amount} for order {$order->order_number} was processed. Access for refunded items was removed.",
                '/student/orders'));
            return $refund->fresh();
        });
    }
    private function reverseLedger(Order $order,int $orderItemId): void
    {
        $originals=FinancialTransaction::where('order_id',$order->id)
            ->whereIn('type',['sale','platform_commission','teacher_earning','assistant_compensation'])
            ->get()->filter(fn($tx)=>($tx->meta['order_item_id']??null)==$orderItemId);
        foreach($originals as $tx){
            FinancialTransaction::firstOrCreate(
                ['reference'=>'refund-'.$tx->reference],
                ['type'=>'refund','beneficiary_user_id'=>$tx->beneficiary_user_id,
                 'course_id'=>$tx->course_id,'order_id'=>$order->id,
                 'gross_amount'=>$tx->gross_amount,'amount'=>-1*(float)$tx->amount,
                 'currency'=>$tx->currency,'status'=>'available','available_at'=>now(),
                 'rule_snapshot'=>$tx->rule_snapshot,
                 'meta'=>['reverses_reference'=>$tx->reference,'reverses_type'=>$tx->type,'order_item_id'=>$orderItemId]]);
        }
    }
    private function reverseLegacyLedger(Order $order): void
    {
        $originals=FinancialTransaction::where('order_id',$order->id)
            ->whereIn('type',['sale','platform_commission','teacher_earning','assistant_compensation'])
            ->get()->filter(fn($tx)=>empty($tx->meta['order_item_id']));
        foreach($originals as $tx){
            FinancialTransaction::firstOrCreate(
                ['reference'=>'refund-'.$tx->reference],
                ['type'=>'refund','beneficiary_user_id'=>$tx->beneficiary_user_id,
                 'course_id'=>$tx->course_id,'order_id'=>$order->id,
                 'gross_amount'=>$tx->gross_amount,'amount'=>-1*(float)$tx->amount,
                 'currency'=>$tx->currency,'status'=>'available','available_at'=>now(),
                 'rule_snapshot'=>$tx->rule_snapshot,
                 'meta'=>['reverses_reference'=>$tx->reference,'reverses_type'=>$tx->type]]);
        }
    }
}
