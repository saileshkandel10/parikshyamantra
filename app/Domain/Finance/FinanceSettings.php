<?php
namespace App\Domain\Finance;
use App\Models\FinanceSetting;
use Illuminate\Support\Facades\Schema;
/** Central-admin controlled finance settings (key-value). */
class FinanceSettings
{
    public const DEFAULTS = [
        'bank_name'=>'','account_name'=>'','account_number'=>'','branch'=>'',
        'esewa_id'=>'','khalti_id'=>'',
        'instructions_en'=>'Transfer the total amount to the account below, then upload your payment proof (screenshot or receipt). Access is granted after our team verifies the payment.',
        'instructions_ne'=>'तलको खातामा कुल रकम पठाउनुहोस् र भुक्तानी प्रमाण (स्क्रिनसट वा रसिद) अपलोड गर्नुहोस्। हाम्रो टोलीले प्रमाणित गरेपछि पहुँच दिइनेछ।',
        'tax_percent'=>'0','currency'=>'NPR',
        'gateway_esewa_enabled'=>'0','gateway_khalti_enabled'=>'0','gateway_fonepay_enabled'=>'0',
    ];
    public function all(): array
    {
        $stored = Schema::hasTable('finance_settings')
            ? FinanceSetting::pluck('value','key')->all() : [];
        return array_merge(self::DEFAULTS, $stored);
    }
    public function get(string $key, ?string $default=null): ?string
    {
        $all=$this->all(); return $all[$key] ?? $default;
    }
    public function setMany(array $values): void
    {
        foreach ($values as $k=>$v) {
            if (!array_key_exists($k, self::DEFAULTS)) continue;
            FinanceSetting::updateOrCreate(['key'=>$k],['value'=>(string)$v]);
        }
    }
    public function taxPercent(): float { return max(0,(float)$this->get('tax_percent','0')); }
    public function gatewayEnabled(string $provider): bool
    {
        if ($this->get("gateway_{$provider}_enabled") !== '1') return false;
        $cfg = config("payments.$provider",[]);
        return match($provider){
            'esewa'=>!empty($cfg['product_code']) && !empty($cfg['secret']),
            'khalti'=>!empty($cfg['secret']),
            'fonepay'=>!empty($cfg['merchant_code']) && !empty($cfg['secret']) && !empty($cfg['api_url']),
            default=>false,
        };
    }
    /** Public-safe subset shown at checkout (no secrets ever stored here). */
    public function checkoutInfo(): array
    {
        $a=$this->all();
        return [
            'bank_name'=>$a['bank_name'],'account_name'=>$a['account_name'],
            'account_number'=>$a['account_number'],'branch'=>$a['branch'],
            'esewa_id'=>$a['esewa_id'],'khalti_id'=>$a['khalti_id'],
            'instructions_en'=>$a['instructions_en'],'instructions_ne'=>$a['instructions_ne'],
            'currency'=>$a['currency'],
            'gateways'=>[
                'esewa'=>$this->gatewayEnabled('esewa'),
                'khalti'=>$this->gatewayEnabled('khalti'),
                'fonepay'=>$this->gatewayEnabled('fonepay'),
            ],
        ];
    }
}
