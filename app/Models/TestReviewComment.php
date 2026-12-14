<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TestReviewComment extends Model { protected $guarded=[]; protected $fillable=['exam_test_id','user_id','body','created_at','updated_at'];
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); } }
