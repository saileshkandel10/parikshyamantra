<?php

namespace App\Http\Controllers;

use App\Http\Requests\Applications\InstitutionApplicationRequest;
use App\Models\InstitutionApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InstitutionApplicationController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Applications/Institution', [
            'application' => $user->institutionApplications()->latest('id')->first()?->only([
                'id', 'organization_name', 'type', 'registration_number', 'address', 'district',
                'contact_email', 'contact_phone', 'website', 'description',
                'status', 'review_notes', 'reviewed_at', 'created_at', 'organization_id',
            ]),
            'organizations' => $user->activeOrganizations()->get()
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

    public function store(InstitutionApplicationRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->institutionApplications()->where('status', InstitutionApplication::STATUS_PENDING)->exists()) {
            throw ValidationException::withMessages([
                'organization_name' => 'You already have a pending institution application.',
            ]);
        }

        $documentPath = $request->hasFile('document')
            ? $request->file('document')->store('applications/institution', 'private')
            : null;

        InstitutionApplication::create([
            'user_id' => $user->id,
            'organization_name' => $request->validated('organization_name'),
            'type' => $request->validated('type'),
            'registration_number' => $request->validated('registration_number'),
            'address' => $request->validated('address'),
            'district' => $request->validated('district'),
            'contact_email' => $request->validated('contact_email'),
            'contact_phone' => $request->validated('contact_phone'),
            'website' => $request->validated('website'),
            'description' => $request->validated('description'),
            'document_path' => $documentPath,
            'status' => InstitutionApplication::STATUS_PENDING,
        ]);

        return back()->with('success', 'Institution application submitted. We will review it and notify you.');
    }
}
