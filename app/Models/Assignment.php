<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class Assignment extends Model {
 use SoftDeletes;
 protected $guarded=[]; protected $fillable=['course_id','course_section_id','title_en','title_ne','instructions_en','instructions_ne','due_at','max_marks','allow_file','allow_text','status','created_by','created_at','updated_at','deleted_at'];
 protected function casts(): array { return ['due_at'=>'datetime','max_marks'=>'decimal:2','allow_file'=>'boolean','allow_text'=>'boolean']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function section(): BelongsTo { return $this->belongsTo(CourseSection::class,'course_section_id'); }
 public function submissions(): HasMany { return $this->hasMany(AssignmentSubmission::class); }
 public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
}
