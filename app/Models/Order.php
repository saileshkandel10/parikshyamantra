<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
class Order extends Model {
 protected $guarded=[];
 protected function casts(): array { return ['amount'=>'decimal:2','subtotal'=>'decimal:2','discount'=>'decimal:2','tax'=>'decimal:2','total'=>'decimal:2','paid_at'=>'datetime','meta'=>'array']; }
 protected static function booted(): void {
   static::creating(fn($m)=>$m->order_number ??= 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)));
 }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function items(){ return $this->hasMany(OrderItem::class); }
 public function coupon(){ return $this->belongsTo(Coupon::class); }
 public function organization(){ return $this->belongsTo(Organization::class); }
 public function invoice(){ return $this->belongsTo(Invoice::class); }
 public function proofs(){ return $this->hasMany(PaymentProof::class); }
 public function transactions(){ return $this->hasMany(PaymentTransaction::class); }
 public function itemTitle(): ?string {
   if ($this->relationLoaded('items') && $this->items->isNotEmpty())
     return $this->items->pluck('title_snapshot')->implode(', ');
   return match($this->item_type){
     'course'=>Course::withTrashed()->find($this->item_id)?->title_en,
     'test','exam_test'=>ExamTest::withTrashed()->find($this->item_id)?->title_en,
     default=>$this->items()->value('title_snapshot') };
 }
}
