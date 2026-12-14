<?php
namespace App\Domain\Communication;
use App\Mail\BrandedMail;
use App\Models\EmailLog;
use Illuminate\Support\Facades\Mail;

/** Sends mail and records email_logs (to/subject/template/status/error). */
class MailLogger {
    public function send(string $to, BrandedMail $mail): bool {
        try {
            Mail::to($to)->queue($mail);
            EmailLog::create(['to_address'=>$to,'subject'=>$mail->subjectLine,
                'template'=>$mail->template,'status'=>'queued']);
            return true;
        } catch (\Throwable $e) {
            EmailLog::create(['to_address'=>$to,'subject'=>$mail->subjectLine,
                'template'=>$mail->template,'status'=>'failed','error'=>substr($e->getMessage(),0,500)]);
            return false;
        }
    }
}
