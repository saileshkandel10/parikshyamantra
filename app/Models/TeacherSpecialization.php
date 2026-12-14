<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TeacherSpecialization extends Model {
 protected $guarded=[]; protected $fillable=['teacher_profile_id','subject_id','examination_category_id','created_at','updated_at'];
 public function teacherProfile(): BelongsTo { return $this->belongsTo(TeacherProfile::class); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
}
