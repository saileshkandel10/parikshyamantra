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
 public function progress(): HasMany { return $this->hasMany(LessonProgress::class); }
 /** Allowlisted embed URL (YouTube/Vimeo) or null. Never arbitrary iframes. */
 public function embedUrl(): ?string {
   $u=(string)$this->video_url; if($u==='') return null;
   if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~',$u,$m))
     return 'https://www.youtube-nocookie.com/embed/'.$m[1];
   if (preg_match('~vimeo\.com/(?:video/)?(\d+)~',$u,$m))
     return 'https://player.vimeo.com/video/'.$m[1];
   return null;
 }
 public static function isAllowedVideoUrl(?string $u): bool {
   if (!$u) return true;
   return (bool) preg_match('~^(https://)?(www\.)?(youtube\.com|youtu\.be|vimeo\.com)/~',$u);
 }
}
