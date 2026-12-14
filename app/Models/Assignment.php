<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class Assignment extends Model {
 use SoftDeletes;
 protected $guarded=['id'];
 protected function casts(): array { return ['due_at'=>'datetime','max_marks'=>'decimal:2','allow_file'=>'boolean','allow_text'=>'boolean']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function section(): BelongsTo { return $this->belongsTo(CourseSection::class,'course_section_id'); }
 public function submissions(): HasMany { return $this->hasMany(AssignmentSubmission::class); }
 public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
}
