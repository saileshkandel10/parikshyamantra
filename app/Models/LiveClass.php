<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
class LiveClass extends Model {
 use SoftDeletes;
 protected $guarded=[]; protected $fillable=['course_id','host_user_id','title_en','title_ne','description_en','description_ne','starts_at','ends_at','meeting_url','recording_url','status','created_at','updated_at','deleted_at'];
 /** meeting_url is encrypted at rest and never exposed in student payloads. */
 protected $hidden=['meeting_url'];
 protected function casts(): array { return ['starts_at'=>'datetime','ends_at'=>'datetime','meeting_url'=>'encrypted']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function host(): BelongsTo { return $this->belongsTo(User::class,'host_user_id'); }
 public function joinWindowOpen(): bool {
   return in_array($this->status,['scheduled','live'],true)
     && now()->gte($this->starts_at->copy()->subMinutes(15))
     && now()->lte($this->ends_at);
 }
}
