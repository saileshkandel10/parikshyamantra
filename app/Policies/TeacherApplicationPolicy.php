<?php

namespace App\Policies;

use App\Models\TeacherApplication;
use App\Models\User;

class TeacherApplicationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('teacher-applications.review');
    }

    public function view(User $actor, TeacherApplication $application): bool
    {
        return $actor->can('teacher-applications.review') || $actor->is($application->user);
    }

    public function review(User $actor, TeacherApplication $application): bool
    {
        return $actor->can('teacher-applications.review') && $application->isPending();
    }
}
