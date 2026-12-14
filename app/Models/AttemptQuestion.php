<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AttemptQuestion extends Model { protected $guarded=['id'];
 protected $hidden=['answer_key','key_override'];
 protected function casts(): array { return ['snapshot'=>'array','answer_key'=>'array','answer'=>'array','key_override'=>'array','is_marked_for_review'=>'boolean','is_correct'=>'boolean','answered_at'=>'datetime']; }
 public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class,'exam_attempt_id'); }
 public function question(): BelongsTo { return $this->belongsTo(Question::class); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); } }
