<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class RefundRequest extends Model { protected $guarded=[];
 protected function casts(): array { return ['amount'=>'decimal:2','processed_at'=>'datetime']; }
 public function order(){ return $this->belongsTo(Order::class); }
 public function user(){ return $this->belongsTo(User::class); }
 public function item(){ return $this->belongsTo(OrderItem::class,'order_item_id'); } }
