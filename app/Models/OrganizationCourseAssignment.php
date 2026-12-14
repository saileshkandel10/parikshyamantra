<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class OrganizationCourseAssignment extends Model {
 protected $guarded=[]; protected $fillable=['organization_id','course_id','student_group_id','assigned_by','access_starts_at','access_ends_at','status','created_at','updated_at'];
 protected function casts(): array { return ['access_starts_at'=>'datetime','access_ends_at'=>'datetime']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function group(): BelongsTo { return $this->belongsTo(StudentGroup::class,'student_group_id'); }
 public function assigner(): BelongsTo { return $this->belongsTo(User::class,'assigned_by'); }
}
