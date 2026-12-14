<?php
namespace App\Domain\Communication\Sms;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;
class LogSmsDriver extends BaseSmsDriver {
    public function provider(): string { return 'log'; }
    public function configured(): bool { return true; }
    public function send(string $phone, string $text): array {
        if (!PhoneNumber::normalize($phone)) return $this->invalid($phone);
        Log::info('[SMS log driver]', ['to'=>$this->mask($phone),'text'=>$text]);
        $this->log($phone,'sent','log driver');
        return ['ok'=>true,'provider'=>'log','status'=>'sent','response'=>'log driver'];
    }
}
