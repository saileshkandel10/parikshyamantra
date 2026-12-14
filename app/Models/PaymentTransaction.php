<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentTransaction extends Model { protected $guarded=[];
 protected function casts(): array { return ['amount'=>'decimal:2','raw_payload'=>'array','verified_at'=>'datetime']; }
 public function order(){ return $this->belongsTo(Order::class); } }
