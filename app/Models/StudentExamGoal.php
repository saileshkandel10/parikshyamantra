<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class StudentExamGoal extends Model {
 protected $guarded=[]; protected $fillable=['user_id','examination_id','examination_category_id','exam_level_id','target_date','is_primary','created_at','updated_at'];
 protected function casts(): array { return ['target_date'=>'date','is_primary'=>'boolean']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
 public function level(): BelongsTo { return $this->belongsTo(ExamLevel::class,'exam_level_id'); }
 public function label(): string { return $this->examination?->name_en ?? $this->category?->name_en ?? 'Exam goal'; }
}
