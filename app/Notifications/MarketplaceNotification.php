<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
/** Generic database notification for marketplace events (Phase 7). */
class MarketplaceNotification extends Notification {
 public function __construct(public string $title, public string $message, public ?string $url=null) {}
 public function via($n): array { return ['database']; }
 public function toArray($n): array { return ['title'=>$this->title,'message'=>$this->message,'url'=>$this->url]; }
}
