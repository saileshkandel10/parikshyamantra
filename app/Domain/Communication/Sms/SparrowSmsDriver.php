<?php
namespace App\Domain\Communication\Sms;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
/** Sparrow SMS: POST https://api.sparrowsms.com/v2/sms/ (token/from/to/text). */
class SparrowSmsDriver extends BaseSmsDriver {
    public function provider(): string { return 'sparrow'; }
    public function configured(): bool {
        return (bool) config('communication.sms.sparrow.token') && (bool) config('communication.sms.sparrow.from');
    }
    public function send(string $phone, string $text): array {
        $to = PhoneNumber::normalize($phone);
        if (!$to) return $this->invalid($phone);
        if (!$this->configured()) { $this->log($phone,'disabled','Sparrow credentials not configured');
            return ['ok'=>false,'provider'=>'sparrow','status'=>'disabled','response'=>'not configured']; }
        try {
            $res = Http::asForm()->timeout(15)->post('https://api.sparrowsms.com/v2/sms/', [
                'token'=>config('communication.sms.sparrow.token'),
                'from'=>config('communication.sms.sparrow.from'),
                'to'=>ltrim($to,'+'), 'text'=>$text,
            ]);
            $ok = $res->successful();
            $this->log($phone, $ok?'sent':'failed', $res->body());
            return ['ok'=>$ok,'provider'=>'sparrow','status'=>$ok?'sent':'failed','response'=>substr($res->body(),0,300)];
        } catch (\Throwable $e) {
            $this->log($phone,'failed',$e->getMessage());
            return ['ok'=>false,'provider'=>'sparrow','status'=>'failed','response'=>$e->getMessage()];
        }
    }
}
