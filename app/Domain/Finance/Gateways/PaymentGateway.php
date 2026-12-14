<?php
namespace App\Domain\Finance\Gateways;
use App\Models\Order;
use Illuminate\Http\Request;
/**
 * Gateway contract. NEVER trust frontend success: verifyCallback must
 * validate signatures and confirm with the provider server-side before
 * PaymentService::markPaid is called by the controller.
 */
interface PaymentGateway
{
    public function provider(): string;
    /** @return array{type:string,url?:string,fields?:array,redirect?:string} */
    public function initiate(Order $order): array;
    /** @return array{ok:bool,order_id:?int,provider_txn_id:?string,amount:?float,message:string,payload:?array} */
    public function verifyCallback(Request $request): array;
}
