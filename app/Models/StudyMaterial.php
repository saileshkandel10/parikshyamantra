<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
class StudyMaterial extends Model {
 use SoftDeletes;
 protected $guarded=['id'];
 public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function topic(): BelongsTo { return $this->belongsTo(Topic::class); }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function uploader(): BelongsTo { return $this->belongsTo(User::class,'uploaded_by'); }
}
