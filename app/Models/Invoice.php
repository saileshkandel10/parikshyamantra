<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Invoice extends Model { protected $guarded=[];
 protected function casts(): array { return ['items'=>'array','subtotal'=>'decimal:2','discount'=>'decimal:2','tax'=>'decimal:2','total'=>'decimal:2','issued_at'=>'datetime','paid_at'=>'datetime']; }
 public function user(){ return $this->belongsTo(User::class); }
 public function order(){ return $this->belongsTo(Order::class); }
 public function organization(){ return $this->belongsTo(Organization::class); } }
