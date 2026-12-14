<?php
namespace App\Domain\Communication;
use App\Domain\Communication\Sms\SmsManager;
use App\Mail\BrandedMail;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Preference-aware dispatcher (Phase 10): in-app / email / SMS per
 * category. System category always sends in-app + email.
 */
class NotificationDispatcher {
    public function send(User $user, string $category, ?Notification $notification=null,
                         ?BrandedMail $mail=null, ?string $smsText=null): array {
        $sent = ['in_app'=>false,'email'=>false,'sms'=>false];
        if ($notification && NotificationPreferences::allows($user,$category,'in_app')) {
            $user->notify($notification); $sent['in_app']=true;
        }
        if ($mail && $user->email && NotificationPreferences::allows($user,$category,'email')) {
            $sent['email'] = app(MailLogger::class)->send($user->email, $mail);
        }
        if ($smsText && $user->phone && NotificationPreferences::allows($user,$category,'sms')) {
            $sent['sms'] = app(SmsManager::class)->send($user->phone, $smsText)['ok'];
        }
        return $sent;
    }
    /** Convenience: title/message/url across channels. */
    public function notify(User $user, string $category, string $title, string $message, ?string $url=null): array {
        return $this->send($user, $category,
            new \App\Notifications\ContentNotification($title,$message,$url,$category),
            new BrandedMail($category,$title,$title,$message,$url ? url($url) : null,'Open ParikshyaMantra',$user->name),
            $title.': '.$message);
    }
}
