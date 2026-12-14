<?php
namespace App\Domain\Finance\Gateways;
use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
/**
 * eSewa ePay v2. Initiate = signed form POST. Callback = base64 payload;
 * signature verified with HMAC-SHA256 over signed_field_names, then the
 * transaction status API is checked server-side before marking paid.
 */
class EsewaGateway implements PaymentGateway
{
    public function provider(): string { return 'esewa'; }
    public function sign(string $message): string
    {
        return base64_encode(hash_hmac('sha256',$message,(string)config('payments.esewa.secret'),true));
    }
    public function initiate(Order $order): array
    {
        $uuid=$order->order_number.'-'.Str::upper(Str::random(6));
        $total=number_format((float)$order->total,2,'.','');
        $product=(string)config('payments.esewa.product_code');
        $message="total_amount=$total,transaction_uuid=$uuid,product_code=$product";
        PaymentTransaction::firstOrCreate(
            ['provider'=>'esewa','idempotency_key'=>'esewa-init:'.$uuid],
            ['order_id'=>$order->id,'provider_txn_id'=>$uuid,'amount'=>$order->total,
             'currency'=>$order->currency,'status'=>'initiated']);
        return ['type'=>'form','url'=>config('payments.esewa.form_url'),'fields'=>[
            'amount'=>$total,'tax_amount'=>'0','total_amount'=>$total,
            'transaction_uuid'=>$uuid,'product_code'=>$product,
            'product_service_charge'=>'0','product_delivery_charge'=>'0',
            'success_url'=>route('commerce.gateway.callback',['provider'=>'esewa']),
            'failure_url'=>route('commerce.gateway.callback',['provider'=>'esewa','failed'=>1]),
            'signed_field_names'=>'total_amount,transaction_uuid,product_code',
            'signature'=>$this->sign($message),
        ]];
    }
    public function verifyCallback(Request $request): array
    {
        $fail=fn($m)=>['ok'=>false,'order_id'=>null,'provider_txn_id'=>null,'amount'=>null,'message'=>$m,'payload'=>null];
        if ($request->boolean('failed')) return $fail('Payment was cancelled or failed at eSewa.');
        $data=$request->input('data');
        if (!$data) return $fail('Missing eSewa callback data.');
        $decoded=json_decode(base64_decode((string)$data,true)?:'',true);
        if (!is_array($decoded)) return $fail('Invalid eSewa callback payload.');
        $signedNames=explode(',',(string)($decoded['signed_field_names']??''));
        $parts=[];
        foreach($signedNames as $name){
            if (!array_key_exists($name,$decoded)) return $fail('Missing signed field: '.$name);
            $parts[]="$name=".$decoded[$name];
        }
        $expected=$this->sign(implode(',',$parts));
        if (!hash_equals($expected,(string)($decoded['signature']??'')))
            return $fail('eSewa signature verification failed.');
        if (($decoded['status']??null)!=='COMPLETE') return $fail('eSewa payment is not complete.');
        $uuid=(string)($decoded['transaction_uuid']??'');
        $txn=PaymentTransaction::where('provider','esewa')->where('provider_txn_id',$uuid)->first();
        if (!$txn) return $fail('Unknown eSewa transaction.');
        $amount=(float)str_replace(',','',(string)($decoded['total_amount']??0));
        // Server-side status check (never trust the browser payload alone).
        $statusUrl=config('payments.esewa.status_url');
        if ($statusUrl) {
            try {
                $resp=Http::timeout(15)->get($statusUrl,[
                    'product_code'=>config('payments.esewa.product_code'),
                    'total_amount'=>number_format($amount,2,'.',''),
                    'transaction_uuid'=>$uuid,
                ]);
                $body=$resp->json();
                if (!$resp->successful() || ($body['status']??null)!=='COMPLETE')
                    return $fail('eSewa server status check did not confirm completion.');
                if (isset($body['total_amount']) && round((float)str_replace(',','',(string)$body['total_amount']),2)!==round($amount,2))
                    return $fail('eSewa amount mismatch.');
            } catch (\Throwable $e) {
                return $fail('Could not verify with eSewa server. Please contact support with your transaction id.');
            }
        }
        return ['ok'=>true,'order_id'=>$txn->order_id,'provider_txn_id'=>$uuid,
            'amount'=>$amount,'message'=>'Verified','payload'=>$decoded];
    }
}
