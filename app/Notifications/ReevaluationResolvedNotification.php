<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
class ReevaluationResolvedNotification extends Notification {
 public function __construct(public string $title, public ?int $refId=null) {}
 public function via($n): array { return ['database']; }
 public function toArray($n): array {
   $url=str_replace('{id}',(string)$this->refId,'/student/results');
   return ['title'=>'Re-evaluation updated','message'=>str_replace('{title}',$this->title,'Your re-evaluation request was {title}.'),'url'=>$url];
 }
}
