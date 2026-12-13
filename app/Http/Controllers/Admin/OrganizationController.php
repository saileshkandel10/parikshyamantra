<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Central oversight list of organizations. Private organization detail is
 * served through the institution portal under OrganizationPolicy.
 */
class OrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Organization::class);

        return Inertia::render('Admin/Organizations/Index', [
            'organizations' => Organization::with('owner')->withCount('members')
                ->when($request->filled('search'), function ($query) use ($request) {
                    $term = '%'.$request->string('search').'%';
                    $query->where(fn ($q) => $q->where('name', 'like', $term)
                        ->orWhere('district', 'like', $term));
                })
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->latest('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (Organization $organization) => [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'slug' => $organization->slug,
                    'type' => $organization->type,
                    'status' => $organization->status,
                    'district' => $organization->district,
                    'members_count' => $organization->members_count,
                    'owner' => $organization->owner?->only(['id', 'name', 'email']),
                ]),
            'filters' => $request->only(['search', 'status']),
        ]);
    }
}
