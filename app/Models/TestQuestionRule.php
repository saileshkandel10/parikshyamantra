<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TestQuestionRule extends Model { protected $guarded=[]; protected $fillable=['exam_test_id','section_id','subject_id','topic_id','subtopic_id','difficulty','question_type','question_count','marks_per_question','negative_marks','sort_order','created_at','updated_at'];
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function section(): BelongsTo { return $this->belongsTo(TestSection::class,'section_id'); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function topic(): BelongsTo { return $this->belongsTo(Topic::class); }
 public function subtopic(): BelongsTo { return $this->belongsTo(Subtopic::class); } }
