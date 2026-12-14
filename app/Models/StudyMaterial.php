<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
class StudyMaterial extends Model {
 use SoftDeletes, HasContentWorkflow;
 protected $guarded=[];
 // Private file path must NEVER reach any payload.
 protected $hidden=['file_path'];
 protected function casts(): array { return ['price'=>'decimal:2','publish_at'=>'datetime','expires_at'=>'datetime','published_at'=>'datetime']; }
 public function contentAuthorColumn(): string { return 'uploaded_by'; }
 public function effectiveAccessLevel(): string { return $this->access_level ?: ($this->access ?: 'free'); }
 public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
 public function resourceCategory(): BelongsTo { return $this->belongsTo(ResourceCategory::class); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function topic(): BelongsTo { return $this->belongsTo(Topic::class); }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function uploader(): BelongsTo { return $this->belongsTo(User::class,'uploaded_by'); }
}
