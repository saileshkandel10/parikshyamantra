<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AssignmentSubmission extends Model {
 protected $guarded=[]; protected $fillable=['assignment_id','user_id','text','file_path','submitted_at','status','marks','feedback','graded_by','graded_at','created_at','updated_at'];
 protected function casts(): array { return ['submitted_at'=>'datetime','graded_at'=>'datetime','marks'=>'decimal:2']; }
 public function assignment(): BelongsTo { return $this->belongsTo(Assignment::class); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function grader(): BelongsTo { return $this->belongsTo(User::class,'graded_by'); }
}
