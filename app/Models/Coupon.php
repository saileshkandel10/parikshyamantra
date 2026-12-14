<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Coupon extends Model { protected $guarded=[];
 protected function casts(): array { return ['value'=>'decimal:2','min_amount'=>'decimal:2','max_discount'=>'decimal:2','starts_at'=>'datetime','expires_at'=>'datetime','is_active'=>'boolean']; }
 public function redemptions(){ return $this->hasMany(CouponRedemption::class); } }
