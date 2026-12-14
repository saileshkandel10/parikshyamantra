<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class SubscriptionPlan extends Model {
 protected $guarded=[]; protected $fillable=['name_en','name_ne','slug','price','currency','duration_days','student_limit','teacher_limit','features','is_active','sort_order','created_at','updated_at'];
 protected function casts(): array { return ['price'=>'decimal:2','features'=>'array','is_active'=>'boolean']; }
 public function subscriptions(): HasMany { return $this->hasMany(OrganizationSubscription::class); }
}
