<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
class ExaminationSchedule extends Model {
 use SoftDeletes;
 protected $guarded=[]; protected $fillable=['organization_id','exam_test_id','student_group_id','title','starts_at','ends_at','venue','mode','instructions','status','created_by','created_at','updated_at','deleted_at'];
 protected function casts(): array { return ['starts_at'=>'datetime','ends_at'=>'datetime']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function group(): BelongsTo { return $this->belongsTo(StudentGroup::class,'student_group_id'); }
 public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
}
