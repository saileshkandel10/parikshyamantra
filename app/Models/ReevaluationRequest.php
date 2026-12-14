<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ReevaluationRequest extends Model { protected $guarded=[]; protected $fillable=['exam_attempt_id','user_id','reason','status','reviewer_id','resolution_note','old_score','new_score','requested_at','reviewed_at','created_at','updated_at'];
 protected function casts(): array { return ['requested_at'=>'datetime','reviewed_at'=>'datetime','old_score'=>'decimal:2','new_score'=>'decimal:2']; }
 public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class,'exam_attempt_id'); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function reviewer(): BelongsTo { return $this->belongsTo(User::class,'reviewer_id'); } }
