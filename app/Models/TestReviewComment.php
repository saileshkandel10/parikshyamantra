<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TestReviewComment extends Model { protected $guarded=['id'];
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); } }
