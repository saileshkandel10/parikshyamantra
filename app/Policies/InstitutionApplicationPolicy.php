<?php

namespace App\Policies;

use App\Models\InstitutionApplication;
use App\Models\User;

class InstitutionApplicationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('institution-applications.review');
    }

    public function view(User $actor, InstitutionApplication $application): bool
    {
        return $actor->can('institution-applications.review') || $actor->is($application->user);
    }

    public function review(User $actor, InstitutionApplication $application): bool
    {
        return $actor->can('institution-applications.review') && $application->isPending();
    }
}
