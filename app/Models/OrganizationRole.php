<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class OrganizationRole extends Model {
 protected $guarded=[]; protected $fillable=['organization_id','name','slug','permissions','is_system','created_at','updated_at'];
 protected function casts(): array { return ['permissions'=>'array','is_system'=>'boolean']; }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function invitations(): HasMany { return $this->hasMany(OrganizationInvitation::class); }
 public function hasPermission(string $key): bool { return in_array($key, $this->permissions ?? [], true); }
}
