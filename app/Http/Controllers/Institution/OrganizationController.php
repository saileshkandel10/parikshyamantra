<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\Controller;
use App\Http\Requests\Institution\StoreMemberRequest;
use App\Http\Requests\Institution\UpdateMemberRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organization detail + member management, strictly scoped by
 * OrganizationPolicy: a member/teacher of organization A receives 403
 * for organization B. Membership-role escalation is bounded by the
 * actor's own membership role (admins cannot create owners/admins,
 * owners cannot be removed).
 */
class OrganizationController extends Controller
{
    public function show(Request $request, Organization $organization): Response
    {
        $this->authorize('view', $organization);

        $actorRole = $request->user()->organizationRole($organization);

        return Inertia::render('Institution/Organizations/Show', [
            'organization' => [
                ...$organization->only([
                    'id', 'name', 'slug', 'type', 'status', 'registration_number',
                    'email', 'phone', 'website', 'address', 'district', 'description',
                ]),
                'owner' => $organization->owner?->only(['id', 'name', 'email']),
            ],
            'members' => $organization->members()->orderBy('name')->get()
                ->map(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'membership_role' => $member->pivot->membership_role,
                    'membership_status' => $member->pivot->status,
                    'is_owner' => $member->pivot->membership_role === 'owner',
                ])->values(),
            'actorMembershipRole' => $actorRole,
            'canManageMembers' => $request->user()->can('manageMembers', $organization),
        ]);
    }

    public function storeMember(
        StoreMemberRequest $request,
        Organization $organization,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('manageMembers', $organization);

        $actorRole = $request->user()->organizationRole($organization);
        $newRole = $request->validated('membership_role');

        $this->guardEscalation($actorRole, $newRole, $request->user()->isSuperAdmin());

        $member = User::where('email', $request->validated('email'))->firstOrFail();

        if ($organization->members()->where('users.id', $member->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'That user is already a member of this organization.',
            ]);
        }

        $organization->members()->attach($member->id, [
            'membership_role' => $newRole,
            'status' => 'active',
        ]);

        $audit->log('organization.member-added', $request->user(), $organization, null, [
            'member_id' => $member->id,
            'membership_role' => $newRole,
        ]);

        return back()->with('success', 'Member added.');
    }

    public function updateMember(
        UpdateMemberRequest $request,
        Organization $organization,
        User $member,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('manageMembers', $organization);

        $pivot = $this->membershipPivot($organization, $member);
        $actorRole = $request->user()->organizationRole($organization);
        $newRole = $request->validated('membership_role');

        if ($pivot->membership_role === 'owner' && ! $request->user()->isSuperAdmin()) {
            abort(403, 'The organization owner role cannot be changed here.');
        }

        $this->guardEscalation($actorRole, $newRole, $request->user()->isSuperAdmin());
        $this->guardEscalation($actorRole, $pivot->membership_role, $request->user()->isSuperAdmin());

        $organization->members()->updateExistingPivot($member->id, [
            'membership_role' => $newRole,
        ]);

        $audit->log('organization.member-updated', $request->user(), $organization,
            ['member_id' => $member->id, 'membership_role' => $pivot->membership_role],
            ['member_id' => $member->id, 'membership_role' => $newRole]);

        return back()->with('success', 'Member role updated.');
    }

    public function destroyMember(
        Request $request,
        Organization $organization,
        User $member,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('manageMembers', $organization);

        $pivot = $this->membershipPivot($organization, $member);

        if ($pivot->membership_role === 'owner') {
            abort(403, 'The organization owner cannot be removed.');
        }

        if ($request->user()->is($member)) {
            abort(403, 'You cannot remove yourself from the organization here.');
        }

        $actorRole = $request->user()->organizationRole($organization);
        $this->guardEscalation($actorRole, $pivot->membership_role, $request->user()->isSuperAdmin());

        $organization->members()->detach($member->id);

        $audit->log('organization.member-removed', $request->user(), $organization,
            ['member_id' => $member->id, 'membership_role' => $pivot->membership_role], null);

        return back()->with('success', 'Member removed.');
    }

    private function membershipPivot(Organization $organization, User $member): object
    {
        $record = $organization->members()->where('users.id', $member->id)->first();

        abort_if($record === null, 404, 'That user is not a member of this organization.');

        return $record->pivot;
    }

    /**
     * Owners may grant/manage any membership role; admins may only
     * grant/manage staff, teacher and student memberships.
     */
    private function guardEscalation(?string $actorRole, string $targetRole, bool $isSuperAdmin): void
    {
        if ($isSuperAdmin || $actorRole === 'owner') {
            return;
        }

        if ($actorRole === 'admin' && in_array($targetRole, ['staff', 'teacher', 'student'], true)) {
            return;
        }

        abort(403, 'You cannot manage memberships at that level.');
    }
}
