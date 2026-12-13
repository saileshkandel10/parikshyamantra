<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Teacher/Dashboard', [
            'teacherProfile' => $user->teacherProfile?->only([
                'type', 'headline', 'bio', 'qualification', 'experience_years',
                'subjects', 'is_verified', 'verified_at',
            ]),
            // Only the teacher's own organization memberships.
            'organizations' => $user->activeOrganizations()->orderBy('name')->get()
                ->map(fn ($org) => [
                    'id' => $org->id,
                    'name' => $org->name,
                    'slug' => $org->slug,
                    'type' => $org->type,
                    'status' => $org->status,
                    'membership_role' => $org->pivot->membership_role,
                ])->values(),
        ]);
    }
}
