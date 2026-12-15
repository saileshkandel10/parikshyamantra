<?php
namespace App\Mail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Branded, queued transactional mail (Phase 10). Template key is logged. */
class BrandedMail extends Mailable implements ShouldQueue {
    use Queueable, SerializesModels;
    public function __construct(
        public string $template, public string $subjectLine,
        public string $heading, public string $bodyText,
        public ?string $actionUrl=null, public ?string $actionLabel=null,
        public ?string $recipientName=null,
        // Plaintext OTP for delivery in the mail body only; tests read
        // it from the faked mailable. Never expose via API/logs/DB.
        public ?string $otpCode=null) {}
    public function envelope(): Envelope { return new Envelope(subject: $this->subjectLine); }
    public function content(): Content {
        return new Content(view: 'emails.branded', with: [
            'heading'=>$this->heading,'bodyText'=>$this->bodyText,
            'actionUrl'=>$this->actionUrl,'actionLabel'=>$this->actionLabel,
            'recipientName'=>$this->recipientName,
        ]);
    }
    // Named constructors for the Phase 10 templates.
    public static function welcome(string $name): self {
        return new self('welcome','Welcome to ParikshyaMantra','Welcome to ParikshyaMantra',
            'Your account is ready. Choose your examination goal, explore courses and practice tests, and start preparing with purpose.',
            url('/student'), 'Open your dashboard', $name);
    }
    public static function otp(string $name, string $code, string $purpose): self {
        $reset = $purpose === 'password_reset';
        $subject = $reset ? 'Your ParikshyaMantra password reset code'
            : 'Verify your ParikshyaMantra email';
        $action = $reset ? 'reset your password' : 'verify your email address';
        return new self($reset ? 'otp_password_reset' : 'otp_email_verification',
            $subject, $subject,
            "Your 6-digit code to {$action} is: {$code}\n\n"
            .'This code expires in 10 minutes. If you did not request it, ignore this email.',
            null, null, $name, $code);
    }
    public static function orderPaid(string $name, string $orderNumber, string $amount): self {
        return new self('order_paid','Payment confirmed — '.$orderNumber,'Payment confirmed',
            "We have confirmed payment of {$amount} for order {$orderNumber}. Your access is now active.",
            url('/student/orders'), 'View your orders', $name);
    }
    public static function proofRejected(string $name, string $orderNumber, ?string $reason=null): self {
        return new self('proof_rejected','Payment proof needs attention — '.$orderNumber,'Payment proof rejected',
            "The payment proof for order {$orderNumber} could not be verified.".($reason ? " Reason: {$reason}" : '').' Please upload a clear proof again.',
            url('/student/orders'), 'Re-upload proof', $name);
    }
    public static function resultReleased(string $name, string $testTitle, ?string $url=null): self {
        return new self('result_released','Your result is ready','Result released',
            "Your result for {$testTitle} has been released.", $url ?: url('/student/results'), 'View result', $name);
    }
    public static function certificateIssued(string $name, string $title): self {
        return new self('certificate_issued','Certificate issued','Certificate issued',
            "Your certificate “{$title}” has been issued.", url('/student/certificates'), 'View certificates', $name);
    }
    public static function noticePublished(string $name, string $title, string $url): self {
        return new self('notice_published','New notice: '.$title,$title,
            'A new notice has been published on ParikshyaMantra.', $url, 'Read the notice', $name);
    }
    public static function subscriptionExpiry(string $name, string $plan, string $when): self {
        return new self('subscription_expiry','Your subscription is ending soon','Subscription ending soon',
            "Your {$plan} subscription {$when}. Renew to keep your access uninterrupted.",
            url('/student/subscriptions'), 'Renew subscription', $name);
    }
}
