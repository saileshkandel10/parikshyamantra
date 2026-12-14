<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class LessonProgress extends Model {
 protected $guarded=[]; protected $fillable=['user_id','course_lesson_id','status','watched_seconds','completed_at','created_at','updated_at'];
 protected function casts(): array { return ['completed_at'=>'datetime']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function lesson(): BelongsTo { return $this->belongsTo(CourseLesson::class,'course_lesson_id'); }
}
