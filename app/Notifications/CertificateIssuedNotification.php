<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
class CertificateIssuedNotification extends Notification {
 public function __construct(public string $title, public ?int $refId=null) {}
 public function via($n): array { return ['database']; }
 public function toArray($n): array {
   $url=str_replace('{id}',(string)$this->refId,'/student/certificates');
   return ['title'=>'Certificate issued','message'=>str_replace('{title}',$this->title,'Your certificate {title} has been issued.'),'url'=>$url];
 }
}
