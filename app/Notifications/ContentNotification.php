<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
/** Generic in-app notification carrying category + deep link (Phase 10). */
class ContentNotification extends Notification {
    public function __construct(
        public string $title, public string $message,
        public ?string $url=null, public string $category='system') {}
    public function via($n): array { return ['database']; }
    public function toArray($n): array {
        return ['title'=>$this->title,'message'=>$this->message,'url'=>$this->url,'category'=>$this->category];
    }
}
