<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;
/**
 * Immutable ledger row. Corrections are new reversal/adjustment rows;
 * existing rows are never updated or deleted (model guard below).
 * Status transitions pending->available are computed from available_at
 * at read time, so no mutation is needed.
 */
class FinancialTransaction extends Model {
 protected $guarded=[]; protected $fillable=['type','beneficiary_user_id','course_id','order_id','payout_request_id','gross_amount','amount','currency','status','available_at','reference','rule_snapshot','meta','created_at','updated_at'];
 protected function casts(): array { return ['gross_amount'=>'decimal:2','amount'=>'decimal:2','available_at'=>'datetime','rule_snapshot'=>'array','meta'=>'array']; }
 protected static function booted(): void {
   static::updating(fn() => throw new RuntimeException('Financial transactions are immutable.'));
   static::deleting(fn() => throw new RuntimeException('Financial transactions are immutable.'));
 }
 public function beneficiary(): BelongsTo { return $this->belongsTo(User::class,'beneficiary_user_id'); }
 public function course(): BelongsTo { return $this->belongsTo(Course::class); }
 public function order(): BelongsTo { return $this->belongsTo(Order::class); }
 public function payoutRequest(): BelongsTo { return $this->belongsTo(PayoutRequest::class); }
 public function effectiveStatus(): string {
   if ($this->status==='pending' && $this->available_at && $this->available_at->isPast()) return 'available';
   return $this->status;
 }
}
