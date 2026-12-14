<?php
namespace App\Domain\Finance\Gateways;
use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
/**
 * Fonepay dynamic QR. Requires merchant onboarding: FONEPAY_MERCHANT_CODE,
 * FONEPAY_SECRET_KEY and FONEPAY_API_URL from Fonepay's merchant pack.
 * The signed request builder follows Fonepay's HMAC-SHA512 dataValidation
 * pattern (comma-joined fields signed with the merchant secret). Until a
 * merchant account + their callback spec are provided, verifyCallback
 * refuses to mark anything paid — manual verification remains the path.
 */
class FonepayGateway implements PaymentGateway
{
    public function provider(): string { return 'fonepay'; }
    public function signedRequest(Order $order): array
    {
        $fields=[
            'merchantCode'=>(string)config('payments.fonepay.merchant_code'),
            'amount'=>number_format((float)$order->total,2,'.',''),
            'prn'=>$order->order_number.'-'.Str::upper(Str::random(6)),
            'remarks1'=>'ParikshyaMantra order '.$order->order_number,
            'remarks2'=>'',
        ];
        $message=implode(',',[$fields['merchantCode'],$fields['amount'],$fields['prn'],
            $fields['remarks1'],$fields['remarks2']]);
        $fields['dataValidation']=hash_hmac('sha512',$message,(string)config('payments.fonepay.secret'));
        return $fields;
    }
    public function initiate(Order $order): array
    {
        $fields=$this->signedRequest($order);
        PaymentTransaction::firstOrCreate(
            ['provider'=>'fonepay','provider_txn_id'=>$fields['prn']],
            ['order_id'=>$order->id,'amount'=>$order->total,'currency'=>$order->currency,
             'status'=>'initiated','idempotency_key'=>'fonepay:'.$fields['prn']]);
        return ['type'=>'form','url'=>(string)config('payments.fonepay.api_url'),'fields'=>$fields];
    }
    public function verifyCallback(Request $request): array
    {
        // Do not trust any callback until Fonepay merchant callback spec +
        // credentials are configured and server verification is wired.
        return ['ok'=>false,'order_id'=>null,'provider_txn_id'=>null,'amount'=>null,
            'message'=>'Fonepay requires merchant onboarding before callbacks can be verified. Please use manual payment proof for now.',
            'payload'=>null];
    }
}
