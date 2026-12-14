<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AttemptEvent extends Model { protected $guarded=[]; public $timestamps=false; protected $fillable=['exam_attempt_id','user_id','event','ip_address','user_agent','meta','created_at'];
 protected function casts(): array { return ['meta'=>'array','created_at'=>'datetime']; }
 public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class,'exam_attempt_id'); } }
