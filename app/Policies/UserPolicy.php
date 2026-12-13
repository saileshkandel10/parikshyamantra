<?php

namespace App\Policies;

use App\Models\User;

/**
 * User administration. Fine-grained guardrails (Admin cannot touch
 * Super Admin/Admin accounts or assign privileged roles, nobody can
 * suspend themselves) are enforced here and re-checked in controllers.
 * Super Admin bypasses via Gate::before, except self-suspension which
 * controllers always block.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->can('users.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(User $actor, User $target): bool
    {
        if (! $actor->can('users.update')) {
            return false;
        }

        // Non-Super-Admins cannot edit privileged accounts.
        if (! $actor->isSuperAdmin() && $target->isCentralAdmin()) {
            return false;
        }

        return true;
    }

    public function assignRoles(User $actor, User $target): bool
    {
        if (! $actor->can('users.assign-roles')) {
            return false;
        }

        if (! $actor->isSuperAdmin() && $target->isCentralAdmin()) {
            return false;
        }

        return true;
    }

    public function suspend(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false; // nobody suspends themselves, not even Super Admin
        }

        if (! $actor->can('users.suspend')) {
            return false;
        }

        // Only a Super Admin may suspend a Super Admin / Admin account.
        if (! $actor->isSuperAdmin() && $target->isCentralAdmin()) {
            return false;
        }

        return true;
    }

    public function activate(User $actor, User $target): bool
    {
        return $this->suspend($actor, $target) || ($actor->can('users.suspend') && ! $actor->is($target)
            && ($actor->isSuperAdmin() || ! $target->isCentralAdmin()));
    }
}
