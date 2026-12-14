<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Enrollment extends Model {
 protected $guarded=['id'];
 protected function casts(): array { return ['enrolled_at'=>'datetime','completed_at'=>'datetime','progress_percent'=>'decimal:2']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
}
