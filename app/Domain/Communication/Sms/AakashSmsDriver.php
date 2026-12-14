<?php
namespace App\Domain\Communication\Sms;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
/** Aakash SMS: POST https://sms.aakashsms.com/sms/v3/send (auth_token/to/text). */
class AakashSmsDriver extends BaseSmsDriver {
    public function provider(): string { return 'aakash'; }
    public function configured(): bool { return (bool) config('communication.sms.aakash.auth_token'); }
    public function send(string $phone, string $text): array {
        $to = PhoneNumber::normalize($phone);
        if (!$to) return $this->invalid($phone);
        if (!$this->configured()) { $this->log($phone,'disabled','Aakash credentials not configured');
            return ['ok'=>false,'provider'=>'aakash','status'=>'disabled','response'=>'not configured']; }
        try {
            $res = Http::asForm()->timeout(15)->post('https://sms.aakashsms.com/sms/v3/send', [
                'auth_token'=>config('communication.sms.aakash.auth_token'),
                'to'=>substr($to,4), 'text'=>$text,
            ]);
            $ok = $res->successful();
            $this->log($phone, $ok?'sent':'failed', $res->body());
            return ['ok'=>$ok,'provider'=>'aakash','status'=>$ok?'sent':'failed','response'=>substr($res->body(),0,300)];
        } catch (\Throwable $e) {
            $this->log($phone,'failed',$e->getMessage());
            return ['ok'=>false,'provider'=>'aakash','status'=>'failed','response'=>$e->getMessage()];
        }
    }
}
