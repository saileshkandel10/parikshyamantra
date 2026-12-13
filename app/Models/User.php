<?php

namespace App\Models;

use App\Domain\Identity\Roles;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    /**
     * Organization-scoped capabilities granted by membership role.
     * Combined with global Spatie permissions in hasOrganizationPermission().
     *
     * @var array<string, list<string>>
     */
    public const MEMBERSHIP_CAPABILITIES = [
        'owner' => ['organizations.view', 'organizations.update', 'organizations.members.manage'],
        'admin' => ['organizations.view', 'organizations.update', 'organizations.members.manage'],
        'staff' => ['organizations.view'],
        'teacher' => ['organizations.view'],
        'student' => ['organizations.view'],
    ];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'avatar_path',
        'status',
        'suspended_at',
        'suspension_reason',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = ['avatar_url'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Roles::SUPER_ADMIN);
    }

    /** Central platform oversight (Super Admin / Admin). */
    public function isCentralAdmin(): bool
    {
        return $this->hasAnyRole([Roles::SUPER_ADMIN, Roles::ADMIN]);
    }

    public function teacherProfile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class);
    }

    public function teacherApplications(): HasMany
    {
        return $this->hasMany(TeacherApplication::class);
    }

    public function institutionApplications(): HasMany
    {
        return $this->hasMany(InstitutionApplication::class);
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_user')
            ->withPivot(['membership_role', 'status'])
            ->withTimestamps();
    }

    /** Organizations where the user is an ACTIVE member. */
    public function activeOrganizations(): BelongsToMany
    {
        return $this->organizations()->wherePivot('status', 'active');
    }

    public function belongsToOrganization(Organization|int $organization): bool
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;

        if ($this->relationLoaded('organizations')) {
            return $this->organizations->contains(
                fn (Organization $org) => $org->id === $id && $org->pivot->status === 'active'
            );
        }

        return $this->activeOrganizations()->where('organizations.id', $id)->exists();
    }

    /** Active membership role in an organization, or null. */
    public function organizationRole(Organization|int $organization): ?string
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;

        $membership = $this->activeOrganizations()
            ->where('organizations.id', $id)
            ->first();

        return $membership?->pivot->membership_role;
    }

    /**
     * Organization-scoped permission check — the isolation core.
     *
     * - Super Admin / central Admin: platform oversight bypass (documented).
     * - Otherwise the user MUST be an active member of THIS organization;
     *   membership in another organization grants nothing here.
     * - Within the organization, access comes from the membership-role
     *   capability map, or from a matching global Spatie permission held
     *   by an active member.
     */
    public function hasOrganizationPermission(Organization|int $organization, string $permission): bool
    {
        if ($this->isCentralAdmin()) {
            return true;
        }

        $membershipRole = $this->organizationRole($organization);

        if ($membershipRole === null) {
            return false;
        }

        if (in_array($permission, self::MEMBERSHIP_CAPABILITIES[$membershipRole] ?? [], true)) {
            return true;
        }

        return $this->can($permission);
    }
}
