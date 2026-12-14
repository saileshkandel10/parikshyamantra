<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class StudentGroup extends Model {
 use SoftDeletes;
 protected $guarded=[]; protected $fillable=['organization_id','name_en','name_ne','code','description','examination_id','examination_category_id','starts_on','ends_on','status','created_at','updated_at','deleted_at'];
 protected function casts(): array { return ['starts_on'=>'date','ends_on'=>'date']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
 public function students(): BelongsToMany { return $this->belongsToMany(User::class,'group_students')->withPivot('joined_at')->withTimestamps(); }
 public function teachers(): BelongsToMany { return $this->belongsToMany(User::class,'group_teachers')->withPivot('is_lead')->withTimestamps(); }
 public function courseAssignments(): HasMany { return $this->hasMany(OrganizationCourseAssignment::class); }
 public function testAssignments(): HasMany { return $this->hasMany(TestAssignment::class); }
 public function schedules(): HasMany { return $this->hasMany(ExaminationSchedule::class); }
 public function attendanceSessions(): HasMany { return $this->hasMany(AttendanceSession::class); }
}
