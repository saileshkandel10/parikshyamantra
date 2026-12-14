<?php
namespace App\Domain\Finance;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\User;
use RuntimeException;
/** Cart + server-side coupon/tax math. All money decimal 2dp (paisa). */
class CartService
{
    public function __construct(private CatalogService $catalog, private FinanceSettings $settings) {}

    public function add(User $user,string $type,int $id,?int $organizationId=null): CartItem
    {
        $p=$this->catalog->resolve($type,$id,$organizationId);
        if (!$p) throw new RuntimeException('Product not found.');
        if (!$p['purchasable']) throw new RuntimeException($p['reason']??'This product cannot be purchased.');
        if ($type==='institution_subscription') {
            if (!$organizationId || !$user->hasOrgPermission($organizationId,'invoices.pay'))
                throw new RuntimeException('You cannot purchase subscriptions for this institution.');
        }
        if ($this->catalog->owned($user,$type,$id,$organizationId))
            throw new RuntimeException('You already own this item.');
        return CartItem::updateOrCreate(
            ['user_id'=>$user->id,'purchasable_type'=>$type,'purchasable_id'=>$id],
            ['price_snapshot'=>$p['price'],'organization_id'=>$organizationId ?? $p['organization_id']]);
    }
    public function lines(User $user): array
    {
        $out=[];
        foreach (CartItem::where('user_id',$user->id)->oldest()->get() as $item) {
            $p=$this->catalog->resolve($item->purchasable_type,$item->purchasable_id,$item->organization_id);
            if (!$p || !$p['purchasable']) { $item->delete(); continue; }
            $out[]=['cart_item_id'=>$item->id,'type'=>$item->purchasable_type,'id'=>$item->purchasable_id,
                'title'=>$p['title'],'price'=>$p['price'],'seller_teacher_id'=>$p['seller_teacher_id'],
                'organization_id'=>$item->organization_id ?? $p['organization_id']];
        }
        return $out;
    }
    public function validateCoupon(User $user,string $code,array $lines): Coupon
    {
        $coupon=Coupon::whereRaw('UPPER(code)=?', [strtoupper(trim($code))])->first();
        if (!$coupon || !$coupon->is_active) throw new RuntimeException('Coupon is not valid.');
        if ($coupon->starts_at && $coupon->starts_at->isFuture()) throw new RuntimeException('Coupon is not active yet.');
        if ($coupon->expires_at && $coupon->expires_at->isPast()) throw new RuntimeException('Coupon has expired.');
        $eligible=collect($lines)->filter(fn($l)=>$this->catalog->couponAppliesTo($coupon->applies_to,$l['type']));
        if ($eligible->isEmpty()) throw new RuntimeException('Coupon does not apply to items in your cart.');
        $subtotal=collect($lines)->sum('price');
        if ($coupon->min_amount!==null && $subtotal < (float)$coupon->min_amount)
            throw new RuntimeException('Cart total is below the coupon minimum amount.');
        if ($coupon->usage_limit!==null && CouponRedemption::where('coupon_id',$coupon->id)->count() >= $coupon->usage_limit)
            throw new RuntimeException('Coupon usage limit reached.');
        if ($coupon->per_user_limit!==null && CouponRedemption::where('coupon_id',$coupon->id)->where('user_id',$user->id)->count() >= $coupon->per_user_limit)
            throw new RuntimeException('You have already used this coupon the maximum number of times.');
        return $coupon;
    }
    /** Totals with per-line discount allocation (for commission) + tax. */
    public function totals(User $user,?string $couponCode=null): array
    {
        $lines=$this->lines($user);
        $subtotal=round(collect($lines)->sum('price'),2);
        $discount=0.0; $coupon=null;
        if ($couponCode) {
            $coupon=$this->validateCoupon($user,$couponCode,$lines);
            $eligible=round(collect($lines)
                ->filter(fn($l)=>$this->catalog->couponAppliesTo($coupon->applies_to,$l['type']))
                ->sum('price'),2);
            $discount=$coupon->type==='percent'
                ? round($eligible*(float)$coupon->value/100,2)
                : min((float)$coupon->value,$eligible);
            if ($coupon->max_discount!==null) $discount=min($discount,(float)$coupon->max_discount);
            $discount=round(min($discount,$subtotal),2);
        }
        // Allocate discount proportionally across eligible lines.
        $eligibleTotal=round(collect($lines)
            ->filter(fn($l)=>!$coupon || $this->catalog->couponAppliesTo($coupon->applies_to,$l['type']))
            ->sum('price'),2);
        $allocated=0.0;
        foreach ($lines as $i=>$l) {
            $share=0.0;
            if ($discount>0 && $eligibleTotal>0 && $this->catalog->couponAppliesTo($coupon->applies_to,$l['type'])) {
                $share=round($discount*$l['price']/$eligibleTotal,2);
            }
            $lines[$i]['discount']=$share; $allocated=round($allocated+$share,2);
        }
        if ($discount>0 && $lines) { // rounding remainder to last eligible line
            for ($i=count($lines)-1;$i>=0;$i--) {
                if ($this->catalog->couponAppliesTo($coupon->applies_to,$lines[$i]['type'])) {
                    $lines[$i]['discount']=round($lines[$i]['discount']+($discount-$allocated),2); break;
                }
            }
        }
        $taxPercent=$this->settings->taxPercent();
        $tax=0.0;
        foreach ($lines as $i=>$l) {
            $net=round($l['price']-$l['discount'],2);
            $lineTax=round($net*$taxPercent/100,2);
            $lines[$i]['tax']=$lineTax; $lines[$i]['total']=round($net+$lineTax,2);
            $tax=round($tax+$lineTax,2);
        }
        return ['lines'=>$lines,'subtotal'=>$subtotal,'discount'=>$discount,'tax'=>$tax,
            'tax_percent'=>$taxPercent,'total'=>round($subtotal-$discount+$tax,2),
            'coupon'=>$coupon,'currency'=>$this->settings->get('currency','NPR')];
    }
}
