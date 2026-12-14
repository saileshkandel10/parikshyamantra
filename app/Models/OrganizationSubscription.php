<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class OrganizationSubscription extends Model {
 protected $guarded=[]; protected $fillable=['organization_id','subscription_plan_id','status','starts_at','ends_at','trial_ends_at','auto_renew','created_at','updated_at'];
 protected function casts(): array { return ['starts_at'=>'datetime','ends_at'=>'datetime','trial_ends_at'=>'datetime','auto_renew'=>'boolean']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function plan(): BelongsTo { return $this->belongsTo(SubscriptionPlan::class,'subscription_plan_id'); }
 public function invoices(): HasMany { return $this->hasMany(InstitutionInvoice::class); }
 public function isCurrent(): bool { return in_array($this->status,['trial','active'],true) && (!$this->ends_at || $this->ends_at->isFuture()); }
}
