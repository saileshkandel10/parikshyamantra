<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    public const TYPE_INSTITUTION = 'institution';
    public const TYPE_CONSULTANCY = 'consultancy';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'owner_user_id', 'name', 'slug', 'type', 'status',
        'registration_number', 'email', 'phone', 'website',
        'address', 'district', 'description',
        'logo_path', 'cover_path', 'description_en', 'description_ne',
        'pan_vat', 'province', 'established_year_bs',
        'verification_status', 'verified_at', 'verified_by', 'is_public',
    ];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'is_public' => 'boolean'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_user')
            ->withPivot(['membership_role', 'status', 'organization_role_id'])
            ->withTimestamps();
    }

    public function roles(): HasMany { return $this->hasMany(OrganizationRole::class); }
    public function invitations(): HasMany { return $this->hasMany(OrganizationInvitation::class); }
    public function groups(): HasMany { return $this->hasMany(StudentGroup::class); }
    public function courseAssignments(): HasMany { return $this->hasMany(OrganizationCourseAssignment::class); }
    public function testAssignments(): HasMany { return $this->hasMany(TestAssignment::class); }
    public function schedules(): HasMany { return $this->hasMany(ExaminationSchedule::class); }
    public function attendanceSessions(): HasMany { return $this->hasMany(AttendanceSession::class); }
    public function subscriptions(): HasMany { return $this->hasMany(OrganizationSubscription::class); }
    public function invoices(): HasMany { return $this->hasMany(InstitutionInvoice::class); }
    public function courses(): HasMany { return $this->hasMany(Course::class); }
    public function tests(): HasMany { return $this->hasMany(ExamTest::class); }

    public function currentSubscription(): ?OrganizationSubscription
    {
        return $this->subscriptions()->with('plan')
            ->whereIn('status', ['trial', 'active'])
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('ends_at')->first();
    }

    public function studentMembers()
    {
        return $this->activeMembers()->wherePivot('membership_role', 'student');
    }

    public function teacherMembers()
    {
        return $this->activeMembers()->wherePivot('membership_role', 'teacher');
    }

    public function isVerified(): bool
    {
        return $this->verification_status === 'verified' && $this->status === self::STATUS_ACTIVE;
    }

    public function activeMembers(): BelongsToMany
    {
        return $this->members()->wherePivot('status', 'active');
    }

    public function institutionApplications(): HasMany
    {
        return $this->hasMany(InstitutionApplication::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
