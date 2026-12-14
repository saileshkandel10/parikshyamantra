<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class AttendanceSession extends Model {
 protected $guarded=[]; protected $fillable=['organization_id','student_group_id','course_id','live_class_id','examination_schedule_id','title','session_date','marked_by','created_at','updated_at'];
 protected function casts(): array { return ['session_date'=>'date']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function group(): BelongsTo { return $this->belongsTo(StudentGroup::class,'student_group_id'); }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function records(): HasMany { return $this->hasMany(AttendanceRecord::class); }
 public function marker(): BelongsTo { return $this->belongsTo(User::class,'marked_by'); }
}
