<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
class TestPublishedForGoalNotification extends Notification {
 public function __construct(public string $title, public ?int $refId=null) {}
 public function via($n): array { return ['database']; }
 public function toArray($n): array {
   $url=str_replace('{id}',(string)$this->refId,'/student/tests/{id}');
   return ['title'=>'New test for your goal','message'=>str_replace('{title}',$this->title,'{title} matches your examination goal.'),'url'=>$url];
 }
}
