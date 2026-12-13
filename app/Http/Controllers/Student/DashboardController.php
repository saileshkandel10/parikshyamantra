<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Student/Dashboard', [
            'organizations' => $user->activeOrganizations()->orderBy('name')->get()
                ->map(fn ($org) => [
                    'id' => $org->id,
                    'name' => $org->name,
                    'type' => $org->type,
                    'membership_role' => $org->pivot->membership_role,
                ])->values(),
            'phoneVerified' => $user->phone_verified_at !== null,
            'hasPhone' => $user->phone !== null,
        ]);
    }
}
