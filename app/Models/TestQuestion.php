<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TestQuestion extends Model { protected $guarded=[]; protected $fillable=['exam_test_id','question_id','section_id','sort_order','source','marks_override','negative_marks_override','created_at','updated_at'];
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function question(): BelongsTo { return $this->belongsTo(Question::class); }
 public function section(): BelongsTo { return $this->belongsTo(TestSection::class,'section_id'); }
 public function effectiveMarks(): float { return (float)($this->marks_override ?? $this->question->marks); }
 public function effectiveNegative(ExamTest $t): float {
   if ($this->negative_marks_override !== null) return (float)$this->negative_marks_override;
   return match($t->negative_marking_mode){ 'none'=>0.0, 'global'=>(float)($t->negative_marks_global ?? 0), default=>(float)$this->question->negative_marks };
 } }
