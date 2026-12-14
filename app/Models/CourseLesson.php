<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class CourseLesson extends Model {
 use SoftDeletes;
 protected $guarded=['id'];
 protected function casts(): array { return ['is_free_preview'=>'boolean']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function section(): BelongsTo { return $this->belongsTo(CourseSection::class,'course_section_id'); }
 public function assignment(): BelongsTo { return $this->belongsTo(Assignment::class); }
 public function examTest(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function liveClass(): BelongsTo { return $this->belongsTo(LiveClass::class); }
 public function progress(): HasMany { return $this->hasMany(LessonProgress::class); }
 public static function embedUrlFor(?string $u): ?string {
   $u=(string)$u; if($u==='') return null;
   if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~',$u,$m))
     return 'https://www.youtube-nocookie.com/embed/'.$m[1];
   if (preg_match('~vimeo\.com/(?:video/)?(\d+)~',$u,$m))
     return 'https://player.vimeo.com/video/'.$m[1];
   return null;
 }
 /** Allowlisted embed URL (YouTube/Vimeo) or null. Never arbitrary iframes. */
 public function embedUrl(): ?string { return self::embedUrlFor($this->video_url); }
 public static function isAllowedVideoUrl(?string $u): bool {
   if (!$u) return true;
   return (bool) preg_match('~^(https://)?(www\.)?(youtube\.com|youtu\.be|vimeo\.com)/~',$u);
 }
}
