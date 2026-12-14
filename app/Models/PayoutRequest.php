<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class PayoutRequest extends Model {
 protected $guarded=[]; protected $fillable=['user_id','amount','currency','method','account_name','account_number','account_last4','status','reviewer_id','notes','requested_at','processed_at','created_at','updated_at'];
 protected $hidden=['account_number'];
 protected function casts(): array { return ['amount'=>'decimal:2','account_number'=>'encrypted','requested_at'=>'datetime','processed_at'=>'datetime']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function reviewer(): BelongsTo { return $this->belongsTo(User::class,'reviewer_id'); }
 public function transactions(): HasMany { return $this->hasMany(FinancialTransaction::class); }
 public function maskedAccount(): string { return '••••'.($this->account_last4 ?? ''); }
}
