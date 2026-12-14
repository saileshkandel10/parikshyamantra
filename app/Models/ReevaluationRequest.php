<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ReevaluationRequest extends Model { protected $guarded=['id'];
 protected function casts(): array { return ['requested_at'=>'datetime','reviewed_at'=>'datetime','old_score'=>'decimal:2','new_score'=>'decimal:2']; }
 public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class,'exam_attempt_id'); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function reviewer(): BelongsTo { return $this->belongsTo(User::class,'reviewer_id'); } }
