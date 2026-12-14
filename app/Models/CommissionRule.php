<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CommissionRule extends Model {
 protected $guarded=[]; protected $fillable=['scope','course_id','teacher_user_id','platform_share_percent','assistant_share_percent','effective_from','effective_to','is_active','created_by','notes','created_at','updated_at'];
 protected function casts(): array { return ['platform_share_percent'=>'decimal:2','assistant_share_percent'=>'decimal:2','effective_from'=>'date','effective_to'=>'date','is_active'=>'boolean']; }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function teacher(): BelongsTo { return $this->belongsTo(User::class,'teacher_user_id'); }
 public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
 public function appliesOn($date=null): bool {
   $d = $date ? \Carbon\Carbon::parse($date) : now();
   return $this->is_active
     && (!$this->effective_from || $d->gte($this->effective_from->startOfDay()))
     && (!$this->effective_to || $d->lte($this->effective_to->endOfDay()));
 }
}
