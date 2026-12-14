<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CourseReviewComment extends Model {
 protected $guarded=[]; protected $fillable=['course_id','user_id','action','comment','created_at','updated_at'];
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
