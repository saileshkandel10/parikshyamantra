<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrderItem extends Model { protected $guarded=[];
 protected function casts(): array { return ['price'=>'decimal:2','discount'=>'decimal:2','tax'=>'decimal:2','total'=>'decimal:2','meta'=>'array','fulfilled_at'=>'datetime','refunded_at'=>'datetime']; }
 public function order(){ return $this->belongsTo(Order::class); }
 public function seller(){ return $this->belongsTo(User::class,'seller_teacher_id'); } }
