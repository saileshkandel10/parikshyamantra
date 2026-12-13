<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

/**
 * Organization isolation: private organization data is visible only to
 * active members of THAT organization (plus central Admin/Super Admin
 * platform oversight). Membership in another organization grants nothing.
 */
class OrganizationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('organizations.view');
    }

    public function view(User $actor, Organization $organization): bool
    {
        return $actor->hasOrganizationPermission($organization, 'organizations.view');
    }

    public function update(User $actor, Organization $organization): bool
    {
        return $actor->hasOrganizationPermission($organization, 'organizations.update');
    }

    public function manageMembers(User $actor, Organization $organization): bool
    {
        // Only this organization's owner/admin membership manages members.
        // Central Admin has oversight (view) but not member management;
        // Super Admin bypasses via Gate::before.
        return in_array($actor->organizationRole($organization), ['owner', 'admin'], true);
    }
}
