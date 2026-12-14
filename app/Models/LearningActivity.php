<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
class LearningActivity extends Model {
 protected $guarded=[]; protected $fillable=['user_id','activity_type','subject_type','subject_id','meta','occurred_at','created_at','updated_at'];
 protected function casts(): array { return ['meta'=>'array','occurred_at'=>'datetime']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function subject(): MorphTo { return $this->morphTo(); }
 public static function record(User $user,string $type,?Model $subject=null,array $meta=[]): self {
   return self::create(['user_id'=>$user->id,'activity_type'=>$type,
     'subject_type'=>$subject?->getMorphClass(),'subject_id'=>$subject?->getKey(),
     'meta'=>$meta?:null,'occurred_at'=>now()]);
 }
}
