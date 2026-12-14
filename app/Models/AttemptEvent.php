<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AttemptEvent extends Model { protected $guarded=['id']; public $timestamps=false;
 protected function casts(): array { return ['meta'=>'array','created_at'=>'datetime']; }
 public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class,'exam_attempt_id'); } }
