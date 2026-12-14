<?php
namespace App\Jobs;
use App\Domain\Communication\NotificationDispatcher;
use App\Models\NotificationBroadcast;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Admin broadcast to a segment, respecting per-user preferences. */
class SendBroadcastJob implements ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public function __construct(public int $broadcastId) {}
    public static function segmentQuery(NotificationBroadcast $b) {
        $q = User::query()->where('status','active');
        return match($b->segment_type) {
            'role' => $q->role($b->segment_value),
            'organization' => $q->whereHas('organizations', fn($o)=>$o
                ->where('organizations.id',(int)$b->segment_value)->where('organization_user.status','active')),
            default => $q,
        };
    }
    public function handle(NotificationDispatcher $d): void {
        $b = NotificationBroadcast::find($this->broadcastId);
        if (!$b) return;
        $b->update(['status'=>'sending']);
        $channels = $b->channels ?: ['in_app'];
        $count = 0;
        self::segmentQuery($b)->chunkById(200, function($users) use ($b,$d,$channels,&$count) {
            foreach ($users as $u) {
                $d->send($u, $b->category,
                    in_array('in_app',$channels,true) ? new \App\Notifications\ContentNotification($b->title,$b->message,$b->url,$b->category) : null,
                    in_array('email',$channels,true) ? new \App\Mail\BrandedMail('broadcast',$b->title,$b->title,$b->message,$b->url ? url($b->url) : null,'Open ParikshyaMantra',$u->name) : null,
                    in_array('sms',$channels,true) ? $b->title.': '.$b->message : null);
                $count++;
            }
        });
        $b->update(['status'=>'sent','recipients_count'=>$count]);
    }
}
