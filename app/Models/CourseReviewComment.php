<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CourseReviewComment extends Model {
 protected $guarded=['id'];
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
