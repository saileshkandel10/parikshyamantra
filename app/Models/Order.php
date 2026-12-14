<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
class Order extends Model {
 protected $guarded=[]; protected $fillable=['user_id','order_number','item_type','item_id','amount','currency','status','payment_method','paid_at','meta','created_at','updated_at'];
 protected function casts(): array { return ['amount'=>'decimal:2','paid_at'=>'datetime','meta'=>'array']; }
 protected static function booted(): void {
   static::creating(fn($m)=>$m->order_number ??= 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)));
 }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function itemTitle(): ?string {
   return match($this->item_type){
     'course'=>Course::withTrashed()->find($this->item_id)?->title_en,
     'test'=>ExamTest::withTrashed()->find($this->item_id)?->title_en,
     default=>null };
 }
}
