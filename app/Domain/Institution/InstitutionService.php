<?php

namespace App\Domain\Institution;

use App\Domain\Identity\Roles;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Organization;
use App\Models\OrganizationCourseAssignment;
use App\Models\OrganizationRole;
use App\Models\OrganizationSubscription;
use App\Models\StudentGroup;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 8 institution domain service: system roles, memberships
 * (one account across institutions), subscription limits, course
 * assignment enrolment sync. All queries are organization-scoped.
 */
class InstitutionService
{
    /** Create/refresh the 5 system roles for an organization. */
    public function ensureSystemRoles(Organization $org): void
    {
        foreach (OrgPermissions::systemRoles() as $slug => [$name, $permissions]) {
            OrganizationRole::updateOrCreate(
                ['organization_id' => $org->id, 'slug' => $slug],
                ['name' => $name, 'permissions' => $permissions, 'is_system' => true]
            );
        }
        // Link legacy memberships that have no role row yet.
        foreach (DB::table('organization_user')->where('organization_id', $org->id)
                     ->whereNull('organization_role_id')->get() as $member) {
            $roleId = $org->roles()->where('slug', $member->membership_role)->value('id')
                ?? $org->roles()->where('slug', 'staff')->value('id');
            DB::table('organization_user')->where('id', $member->id)
                ->update(['organization_role_id' => $roleId]);
        }
    }

    public function systemRole(Organization $org, string $slug): OrganizationRole
    {
        $this->ensureSystemRoles($org);

        return $org->roles()->where('slug', $slug)->firstOrFail();
    }

    /** Assign Free plan trial when an institution is verified/created. */
    public function assignFreeTrial(Organization $org): ?OrganizationSubscription
    {
        if ($org->currentSubscription()) {
            return $org->currentSubscription();
        }
        $plan = SubscriptionPlan::where('slug', 'free')->first();
        if (! $plan) {
            return null;
        }

        return OrganizationSubscription::create([
            'organization_id' => $org->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'trial',
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
            'trial_ends_at' => now()->addDays(30),
        ]);
    }

    /** Current plan limits (null limit = unlimited; no subscription = Free limits). */
    public function limits(Organization $org): array
    {
        $plan = $org->currentSubscription()?->plan
            ?? SubscriptionPlan::where('slug', 'free')->first();

        return [
            'plan' => $plan,
            'student_limit' => $plan?->student_limit,
            'teacher_limit' => $plan?->teacher_limit,
            'students_used' => $org->studentMembers()->count(),
            'teachers_used' => $org->teacherMembers()->count(),
        ];
    }

    public function guardStudentLimit(Organization $org, int $adding = 1): void
    {
        $limits = $this->limits($org);
        if ($limits['student_limit'] !== null
            && $limits['students_used'] + $adding > $limits['student_limit']) {
            throw ValidationException::withMessages([
                'limit' => "Student limit reached ({$limits['students_used']}/{$limits['student_limit']} on the "
                    .($limits['plan']?->name_en ?? 'Free').' plan). Upgrade the subscription to add more students.',
            ]);
        }
    }

    public function guardTeacherLimit(Organization $org, int $adding = 1): void
    {
        $limits = $this->limits($org);
        if ($limits['teacher_limit'] !== null
            && $limits['teachers_used'] + $adding > $limits['teacher_limit']) {
            throw ValidationException::withMessages([
                'limit' => "Teacher limit reached ({$limits['teachers_used']}/{$limits['teacher_limit']} on the "
                    .($limits['plan']?->name_en ?? 'Free').' plan). Upgrade the subscription to add more teachers.',
            ]);
        }
    }

    /**
     * Attach (or reactivate) a membership for an EXISTING user account.
     * Never creates a duplicate account. Syncs the matching global role
     * so portal access works (Student / Institution Staff / etc.).
     */
    public function attachMember(Organization $org, User $user, string $membershipRole, ?OrganizationRole $role = null): void
    {
        $role ??= $this->systemRole($org, $membershipRole);
        $existing = DB::table('organization_user')
            ->where('organization_id', $org->id)->where('user_id', $user->id)->first();

        if (! $existing || $existing->status !== 'active') {
            if ($membershipRole === 'student') {
                $this->guardStudentLimit($org);
            }
            if ($membershipRole === 'teacher') {
                $this->guardTeacherLimit($org);
            }
        }

        DB::table('organization_user')->updateOrInsert(
            ['organization_id' => $org->id, 'user_id' => $user->id],
            ['membership_role' => $membershipRole, 'organization_role_id' => $role->id,
             'status' => 'active', 'created_at' => $existing?->created_at ?? now(), 'updated_at' => now()]
        );

        $globalRole = match ($membershipRole) {
            'owner' => Roles::INSTITUTION_OWNER,
            'admin' => Roles::INSTITUTION_ADMIN,
            'staff' => Roles::INSTITUTION_STAFF,
            'student' => Roles::STUDENT,
            default => null, // teacher global role comes from teacher verification
        };
        if ($globalRole && ! $user->hasRole($globalRole)) {
            $user->assignRole($globalRole);
        }

        // New student members inherit active course assignments.
        if ($membershipRole === 'student') {
            $this->syncCourseAssignmentsForStudent($org, $user);
        }
    }

    /** Enroll a student into courses assigned to the org / their groups. */
    public function syncCourseAssignmentsForStudent(Organization $org, User $student): void
    {
        $groupIds = $student->studentGroups()
            ->where('student_groups.organization_id', $org->id)
            ->pluck('student_groups.id');

        $assignments = OrganizationCourseAssignment::where('organization_id', $org->id)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('student_group_id')->orWhereIn('student_group_id', $groupIds))
            ->get();

        foreach ($assignments as $assignment) {
            Enrollment::updateOrCreate(
                ['user_id' => $student->id, 'course_id' => $assignment->course_id],
                ['status' => 'active', 'enrolled_at' => now(),
                 'source' => 'organization', 'organization_id' => $org->id]
            );
        }
    }

    /**
     * Assign a course to the whole organization or one group and enroll
     * current student members. Paid third-party courses are blocked
     * until payments/licensing exists (documented, honest).
     */
    public function assignCourse(Organization $org, Course $course, ?StudentGroup $group, User $actor): OrganizationCourseAssignment
    {
        abort_unless($course->status === 'published', 422, 'Only published courses can be assigned.');

        $isOwnCourse = $course->organization_id === $org->id || $course->owner_type === 'organization';
        if ($course->access_type === 'paid' && ! $isOwnCourse) {
            throw ValidationException::withMessages([
                'course_id' => 'This is a paid third-party course. Institution licensing arrives with the payments phase; assignment is blocked for now.',
            ]);
        }
        if ($group && $group->organization_id !== $org->id) {
            abort(403, 'That group belongs to another organization.');
        }

        $assignment = OrganizationCourseAssignment::firstOrCreate(
            ['organization_id' => $org->id, 'course_id' => $course->id,
             'student_group_id' => $group?->id, 'status' => 'active'],
            ['assigned_by' => $actor->id]
        );

        $students = $group
            ? $group->students()->get()
            : $org->studentMembers()->get();

        foreach ($students as $student) {
            Enrollment::updateOrCreate(
                ['user_id' => $student->id, 'course_id' => $course->id],
                ['status' => 'active', 'enrolled_at' => now(),
                 'source' => 'organization', 'organization_id' => $org->id]
            );
        }

        return $assignment;
    }

    /** Unassign: cancel only organization-sourced enrollments. */
    public function unassignCourse(OrganizationCourseAssignment $assignment): void
    {
        DB::transaction(function () use ($assignment) {
            $assignment->update(['status' => 'cancelled']);

            $studentIds = $assignment->student_group_id
                ? $assignment->group->students()->pluck('users.id')
                : $assignment->organization->studentMembers()->pluck('users.id');

            // Keep enrollment if another active assignment covers the student.
            foreach ($studentIds as $studentId) {
                $stillCovered = OrganizationCourseAssignment::where('organization_id', $assignment->organization_id)
                    ->where('course_id', $assignment->course_id)->where('status', 'active')
                    ->where('id', '!=', $assignment->id)
                    ->where(function ($q) use ($studentId) {
                        $q->whereNull('student_group_id')
                          ->orWhereIn('student_group_id', DB::table('group_students')
                              ->where('user_id', $studentId)->pluck('student_group_id'));
                    })->exists();
                if (! $stillCovered) {
                    Enrollment::where('user_id', $studentId)
                        ->where('course_id', $assignment->course_id)
                        ->where('source', 'organization')
                        ->where('organization_id', $assignment->organization_id)
                        ->update(['status' => 'cancelled']);
                }
            }
        });
    }

    public function notifyMembers(Organization $org, iterable $users, string $title, string $message, ?string $url = null): void
    {
        foreach ($users as $user) {
            $user->notify(new MarketplaceNotification($title, $message, $url));
        }
    }
}
