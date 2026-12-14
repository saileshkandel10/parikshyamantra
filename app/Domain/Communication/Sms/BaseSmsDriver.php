<?php
namespace App\Domain\Communication\Sms;
use App\Models\SmsLog;
use App\Support\PhoneNumber;
abstract class BaseSmsDriver implements SmsGateway {
    protected function mask(string $phone): string {
        $n = PhoneNumber::normalize($phone) ?? $phone;
        return strlen($n) > 6 ? substr($n,0,6).'****'.substr($n,-2) : '****';
    }
    protected function log(string $phone, string $status, ?string $response): void {
        // Redact anything credential-shaped before storing.
        $safe = $response ? preg_replace('/(token|auth_token|password|secret)["\'\s:=]+[^\s"\',}]+/i','$1=[redacted]',substr($response,0,500)) : null;
        SmsLog::create(['to_masked'=>$this->mask($phone),'provider'=>$this->provider(),
            'status'=>$status,'response'=>$safe]);
    }
    protected function invalid(string $phone): array {
        $this->log($phone,'failed','Invalid Nepal mobile number');
        return ['ok'=>false,'provider'=>$this->provider(),'status'=>'failed','response'=>'Invalid Nepal mobile number'];
    }
}
