<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        // Only organizations the user actively belongs to — never others.
        $organizations = $user->activeOrganizations()
            ->withCount('members')
            ->orderBy('name')
            ->get()
            ->map(fn ($org) => [
                'id' => $org->id,
                'name' => $org->name,
                'slug' => $org->slug,
                'type' => $org->type,
                'status' => $org->status,
                'district' => $org->district,
                'members_count' => $org->members_count,
                'membership_role' => $org->pivot->membership_role,
            ])->values();

        return Inertia::render('Institution/Dashboard', [
            'organizations' => $organizations,
        ]);
    }
}
