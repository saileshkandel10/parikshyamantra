<?php
namespace App\Domain\Finance\Gateways;
use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
/**
 * Khalti ePayment. Initiate via API (amount in paisa) -> payment_url.
 * Callback carries pidx; the lookup API is the source of truth.
 */
class KhaltiGateway implements PaymentGateway
{
    public function provider(): string { return 'khalti'; }
    private function headers(): array
    {
        return ['Authorization'=>'Key '.config('payments.khalti.secret'),'Content-Type'=>'application/json'];
    }
    public function initiate(Order $order): array
    {
        $resp=Http::timeout(20)->withHeaders($this->headers())
            ->post(config('payments.khalti.initiate_url'),[
                'return_url'=>route('commerce.gateway.callback',['provider'=>'khalti']),
                'website_url'=>config('app.url'),
                'amount'=>(int)round((float)$order->total*100), // paisa
                'purchase_order_id'=>$order->order_number,
                'purchase_order_name'=>'ParikshyaMantra order '.$order->order_number,
            ]);
        if (!$resp->successful() || !$resp->json('payment_url') || !$resp->json('pidx'))
            throw new \RuntimeException('Khalti initiation failed. Please use manual payment or try again.');
        $pidx=(string)$resp->json('pidx');
        PaymentTransaction::firstOrCreate(
            ['provider'=>'khalti','provider_txn_id'=>$pidx],
            ['order_id'=>$order->id,'amount'=>$order->total,'currency'=>$order->currency,
             'status'=>'initiated','idempotency_key'=>'khalti:'.$pidx]);
        return ['type'=>'redirect','redirect'=>(string)$resp->json('payment_url')];
    }
    public function verifyCallback(Request $request): array
    {
        $fail=fn($m)=>['ok'=>false,'order_id'=>null,'provider_txn_id'=>null,'amount'=>null,'message'=>$m,'payload'=>null];
        $pidx=(string)$request->input('pidx','');
        if ($pidx==='') return $fail('Missing Khalti pidx.');
        $txn=PaymentTransaction::where('provider','khalti')->where('provider_txn_id',$pidx)->first();
        if (!$txn) return $fail('Unknown Khalti transaction.');
        try {
            $resp=Http::timeout(20)->withHeaders($this->headers())
                ->post(config('payments.khalti.lookup_url'),['pidx'=>$pidx]);
        } catch (\Throwable $e) {
            return $fail('Could not verify with Khalti server.');
        }
        $body=$resp->json();
        if (!$resp->successful() || ($body['status']??null)!=='Completed')
            return $fail('Khalti lookup did not confirm completion.');
        $amount=round(((int)($body['total_amount']??0))/100,2);
        return ['ok'=>true,'order_id'=>$txn->order_id,'provider_txn_id'=>$pidx,
            'amount'=>$amount,'message'=>'Verified','payload'=>is_array($body)?$body:null];
    }
}
