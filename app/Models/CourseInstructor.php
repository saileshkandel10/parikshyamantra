<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CourseInstructor extends Model {
 protected $guarded=[]; protected $fillable=['course_id','user_id','instructor_role','revenue_share_percent','can_edit','can_manage_students','can_grade','can_view_course_earnings','status','invited_by','responded_at','created_at','updated_at'];
 protected function casts(): array { return ['revenue_share_percent'=>'decimal:2','can_edit'=>'boolean','can_manage_students'=>'boolean','can_grade'=>'boolean','can_view_course_earnings'=>'boolean','responded_at'=>'datetime']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function inviter(): BelongsTo { return $this->belongsTo(User::class,'invited_by'); }
 public function isActive(): bool { return $this->status==='active'; }
}
