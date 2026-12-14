<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AttemptQuestion extends Model { protected $guarded=[]; protected $fillable=['exam_attempt_id','question_id','question_version_id','section_id','subject_id','sort_order','snapshot','answer_key','marks','negative_marks','answer','is_marked_for_review','answered_at','client_revision','is_correct','marks_awarded','key_override','key_override_reason','time_spent_seconds','created_at','updated_at','topic_id'];
 protected $hidden=['answer_key','key_override'];
 protected function casts(): array { return ['snapshot'=>'array','answer_key'=>'array','answer'=>'array','key_override'=>'array','is_marked_for_review'=>'boolean','is_correct'=>'boolean','answered_at'=>'datetime']; }
 public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class,'exam_attempt_id'); }
 public function question(): BelongsTo { return $this->belongsTo(Question::class); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); } }
