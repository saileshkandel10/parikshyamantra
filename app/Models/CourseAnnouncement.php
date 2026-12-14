<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CourseAnnouncement extends Model {
 protected $guarded=['id'];
 protected function casts(): array { return ['published_at'=>'datetime']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function author(): BelongsTo { return $this->belongsTo(User::class,'author_id'); }
}
