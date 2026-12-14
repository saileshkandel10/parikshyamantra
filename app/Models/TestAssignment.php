<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TestAssignment extends Model {
 protected $guarded=[]; protected $fillable=['exam_test_id','organization_id','student_group_id','user_id','assigned_by','due_at','created_at','updated_at'];
 protected function casts(): array { return ['due_at'=>'datetime']; }
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function group(): BelongsTo { return $this->belongsTo(StudentGroup::class,'student_group_id'); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function assigner(): BelongsTo { return $this->belongsTo(User::class,'assigned_by'); }
}
