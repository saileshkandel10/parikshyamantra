<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo; use RuntimeException;
class TestVersion extends Model { protected $guarded=[]; public $timestamps=false; protected $fillable=['exam_test_id','version_number','snapshot','content_hash','created_by','change_note','created_at'];
 protected function casts(): array { return ['snapshot'=>'array','created_at'=>'datetime']; }
 protected static function booted(): void {
   static::updating(fn()=>throw new RuntimeException('Test versions are immutable.'));
   static::deleting(fn()=>throw new RuntimeException('Test versions are immutable.'));
 }
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); } }
