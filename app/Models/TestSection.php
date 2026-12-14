<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo; use Illuminate\Database\Eloquent\Relations\HasMany;
class TestSection extends Model { protected $guarded=[]; protected $fillable=['exam_test_id','subject_id','title_en','title_ne','sort_order','created_at','updated_at'];
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function testQuestions(): HasMany { return $this->hasMany(TestQuestion::class,'section_id'); } }
