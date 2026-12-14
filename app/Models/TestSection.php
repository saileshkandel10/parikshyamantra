<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo; use Illuminate\Database\Eloquent\Relations\HasMany;
class TestSection extends Model { protected $guarded=['id'];
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function testQuestions(): HasMany { return $this->hasMany(TestQuestion::class,'section_id'); } }
