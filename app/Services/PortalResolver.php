<?php

namespace App\Services;

use App\Domain\Identity\Roles;
use App\Models\User;

/**
 * Decides which portals a user may enter and where they land after login.
 * Portal access is role-based; sections inside a portal are additionally
 * gated by permissions/policies.
 */
class PortalResolver
{
    /** @return list<array{key: string, label: string, href: string}> */
    public function portalsFor(User $user): array
    {
        $portals = [];

        if ($user->hasAnyRole(Roles::adminPortal())) {
            $portals[] = ['key' => 'admin', 'label' => 'Admin', 'href' => route('admin.dashboard')];
        }

        if ($user->hasAnyRole(Roles::institutionPortal())) {
            $portals[] = ['key' => 'institution', 'label' => 'Institution', 'href' => route('institution.dashboard')];
        }

        if ($user->hasAnyRole(Roles::teacherPortal())) {
            $portals[] = ['key' => 'teacher', 'label' => 'Teacher', 'href' => route('teacher.dashboard')];
        }

        if ($user->hasRole(Roles::STUDENT)) {
            $portals[] = ['key' => 'student', 'label' => 'Student', 'href' => route('student.dashboard')];
        }

        return $portals;
    }

    /**
     * Post-login landing URL by role priority:
     * admin staff > institution > teacher > student > profile.
     */
    public function homeUrl(User $user): string
    {
        $portals = $this->portalsFor($user);

        return $portals[0]['href'] ?? route('profile.show');
    }
}
