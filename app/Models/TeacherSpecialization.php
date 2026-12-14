<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TeacherSpecialization extends Model {
 protected $guarded=['id'];
 public function teacherProfile(): BelongsTo { return $this->belongsTo(TeacherProfile::class); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
}
