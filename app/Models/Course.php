<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class Course extends Model {
 use SoftDeletes;
 protected $guarded=['id'];
 protected function casts(): array { return ['price'=>'decimal:2','certificate_enabled'=>'boolean']; }
 public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function teacher(): BelongsTo { return $this->belongsTo(User::class,'teacher_id'); }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function lessons(): HasMany { return $this->hasMany(CourseLesson::class)->orderBy('sort_order')->orderBy('id'); }
 public function publishedLessons(): HasMany { return $this->lessons()->where('status','published'); }
 public function materials(): HasMany { return $this->hasMany(StudyMaterial::class); }
 public function enrollments(): HasMany { return $this->hasMany(Enrollment::class); }
}
