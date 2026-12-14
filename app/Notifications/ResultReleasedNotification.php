<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
class ResultReleasedNotification extends Notification {
 public function __construct(public string $title, public ?int $refId=null) {}
 public function via($n): array { return ['database']; }
 public function toArray($n): array {
   $url=str_replace('{id}',(string)$this->refId,'/student/attempts/{id}/result');
   return ['title'=>'Result released','message'=>str_replace('{title}',$this->title,'Your result for {title} is ready.'),'url'=>$url];
 }
}
