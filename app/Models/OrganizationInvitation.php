<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class OrganizationInvitation extends Model {
 protected $guarded=[]; protected $fillable=['organization_id','email','organization_role_id','membership_role','token_hash','invited_by','expires_at','accepted_at','accepted_by','status','created_at','updated_at'];
 protected $hidden=['token_hash'];
 protected function casts(): array { return ['expires_at'=>'datetime','accepted_at'=>'datetime']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function role(): BelongsTo { return $this->belongsTo(OrganizationRole::class,'organization_role_id'); }
 public function inviter(): BelongsTo { return $this->belongsTo(User::class,'invited_by'); }
 public function isPending(): bool { return $this->status==='pending' && $this->expires_at->isFuture(); }
}
