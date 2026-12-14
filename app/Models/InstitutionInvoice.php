<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InstitutionInvoice extends Model {
 protected $guarded=[]; protected $fillable=['organization_id','organization_subscription_id','subscription_plan_id','invoice_number','items','subtotal','tax_percent','tax_amount','total','currency','status','issued_at','due_at','paid_at','payment_method','payment_reference','notes','created_by','created_at','updated_at'];
 protected function casts(): array { return ['items'=>'array','subtotal'=>'decimal:2','tax_percent'=>'decimal:2','tax_amount'=>'decimal:2','total'=>'decimal:2','issued_at'=>'datetime','due_at'=>'datetime','paid_at'=>'datetime']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function subscription(): BelongsTo { return $this->belongsTo(OrganizationSubscription::class,'organization_subscription_id'); }
 public function plan(): BelongsTo { return $this->belongsTo(SubscriptionPlan::class,'subscription_plan_id'); }
 public function displayStatus(): string {
   if ($this->status==='issued' && $this->due_at && $this->due_at->isPast()) return 'overdue';
   return $this->status;
 }
}
