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
        'must_change_password',
        'date_of_birth', 'gender', 'province', 'district', 'municipality',
        'education_level', 'current_qualification', 'academic_background',
        'institution_name', 'graduation_year', 'preferred_language',
        'study_preferences', 'onboarding_step', 'onboarding_completed_at',
        'terms_accepted_at',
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
            'must_change_password' => 'boolean',
            'date_of_birth' => 'date',
            'graduation_year' => 'integer',
            'study_preferences' => 'array',
            'onboarding_step' => 'integer',
            'onboarding_completed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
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

    public function onboardingCompleted(): bool
    {
        return $this->onboarding_completed_at !== null;
    }

    /** All examination goals (category and/or examination rows). */
    public function examinationGoals(): HasMany
    {
        return $this->hasMany(StudentExamGoal::class);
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
            ->withPivot(['membership_role', 'status', 'organization_role_id'])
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

    /** Active membership pivot row for an organization, or null. */
    public function organizationMembership(Organization|int $organization): ?object
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;
        $membership = $this->activeOrganizations()->where('organizations.id', $id)->first();

        return $membership?->pivot;
    }

    /** OrganizationRole assigned to this user's membership, if any. */
    public function organizationRoleModel(Organization|int $organization): ?OrganizationRole
    {
        $pivot = $this->organizationMembership($organization);
        if (! $pivot) {
            return null;
        }
        if (! empty($pivot->organization_role_id)) {
            return OrganizationRole::find($pivot->organization_role_id);
        }
        // Legacy memberships without a role row fall back to the
        // system role matching their membership_role slug.
        $orgId = $organization instanceof Organization ? $organization->id : $organization;

        return OrganizationRole::where('organization_id', $orgId)
            ->where('slug', $pivot->membership_role)->first();
    }

    /** @return list<string> Org permission keys held in this organization. */
    public function orgPermissions(Organization|int $organization): array
    {
        if ($this->isCentralAdmin()) {
            return \App\Domain\Institution\OrgPermissions::all();
        }
        $role = $this->organizationRoleModel($organization);
        if ($role) {
            return $role->permissions ?? [];
        }
        // No role row yet (pre-Phase-8 membership): derive from the
        // membership-role system template so access never widens.
        $membershipRole = $this->organizationRole($organization);
        $template = \App\Domain\Institution\OrgPermissions::systemRoles()[$membershipRole] ?? null;

        return $template ? $template[1] : [];
    }

    /**
     * Phase 8 organization permission check. Central Super Admin/Admin
     * bypass (platform oversight, documented); everyone else must be an
     * active member of THIS organization holding the key on their
     * organization role. Membership in another org grants nothing.
     */
    public function hasOrgPermission(Organization|int $organization, string $key): bool
    {
        if ($this->isCentralAdmin()) {
            return true;
        }

        return in_array($key, $this->orgPermissions($organization), true);
    }

    public function studentGroups()
    {
        return $this->belongsToMany(StudentGroup::class, 'group_students')->withTimestamps();
    }

    public function teacherGroups()
    {
        return $this->belongsToMany(StudentGroup::class, 'group_teachers')
            ->withPivot('is_lead')->withTimestamps();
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
