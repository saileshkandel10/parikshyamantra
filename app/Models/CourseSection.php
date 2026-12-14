<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class CourseSection extends Model {
 use SoftDeletes;
 protected $guarded=[]; protected $fillable=['course_id','title_en','title_ne','description_en','description_ne','sort_order','is_published','created_at','updated_at','deleted_at'];
 protected function casts(): array { return ['is_published'=>'boolean']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function lessons(): HasMany { return $this->hasMany(CourseLesson::class)->orderBy('sort_order')->orderBy('id'); }
 public function assignments(): HasMany { return $this->hasMany(Assignment::class); }
}
