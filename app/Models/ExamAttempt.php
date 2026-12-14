<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo; use Illuminate\Database\Eloquent\Relations\HasMany; use Illuminate\Support\Str;
class ExamAttempt extends Model { protected $guarded=[]; protected $fillable=['uuid','exam_test_id','test_version_id','user_id','attempt_number','status','started_at','expires_at','submitted_at','last_activity_at','ip_address','user_agent','idempotency_key','total_marks','score','percentage','passed','correct_count','incorrect_count','unattempted_count','result_released_at','reevaluation_count','created_at','updated_at'];
 protected function casts(): array { return ['started_at'=>'datetime','expires_at'=>'datetime','submitted_at'=>'datetime','last_activity_at'=>'datetime','result_released_at'=>'datetime','score'=>'decimal:2','percentage'=>'decimal:2','passed'=>'boolean']; }
 protected static function booted(): void { static::creating(fn($m)=>$m->uuid ??= (string)Str::uuid()); }
 public function test(): BelongsTo { return $this->belongsTo(ExamTest::class,'exam_test_id'); }
 public function testVersion(): BelongsTo { return $this->belongsTo(TestVersion::class); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function questions(): HasMany { return $this->hasMany(AttemptQuestion::class,'exam_attempt_id')->orderBy('sort_order'); }
 public function events(): HasMany { return $this->hasMany(AttemptEvent::class,'exam_attempt_id')->latest('id'); }
 public function reevaluations(): HasMany { return $this->hasMany(ReevaluationRequest::class,'exam_attempt_id')->latest(); }
 public function isTerminal(): bool { return in_array($this->status,['submitted','auto_submitted'],true); } }
