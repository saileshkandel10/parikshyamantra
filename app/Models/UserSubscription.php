<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UserSubscription extends Model { protected $guarded=[];
 protected function casts(): array { return ['starts_at'=>'datetime','ends_at'=>'datetime']; }
 public function user(){ return $this->belongsTo(User::class); }
 public function plan(){ return $this->belongsTo(StudentSubscriptionPlan::class,'plan_id'); }
 public function isActiveNow(): bool { return $this->status==='active' && $this->ends_at->isFuture(); } }
