<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
class Certificate extends Model {
 protected $guarded=[]; protected $fillable=['user_id','course_id','exam_test_id','title_en','title_ne','certificate_number','verification_code','issued_at','issued_by','status','created_at','updated_at'];
 protected function casts(): array { return ['issued_at'=>'datetime']; }
 protected static function booted(): void {
   static::creating(function($m){
     $m->certificate_number ??= 'PM-'.now()->format('Y').'-'.strtoupper(Str::random(8));
     $m->verification_code ??= Str::random(40);
     $m->issued_at ??= now();
   });
 }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function examTest(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function issuer(): BelongsTo { return $this->belongsTo(User::class,'issued_by'); }
}
