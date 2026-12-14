<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewInstitutionApplicationRequest;
use App\Models\InstitutionApplication;
use App\Models\Organization;
use App\Domain\Institution\InstitutionService;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class InstitutionApplicationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', InstitutionApplication::class);

        return Inertia::render('Admin/Applications/InstitutionIndex', [
            'applications' => InstitutionApplication::with('user')
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->latest('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (InstitutionApplication $application) => [
                    'id' => $application->id,
                    'organization_name' => $application->organization_name,
                    'type' => $application->type,
                    'district' => $application->district,
                    'applicant' => $application->user->only(['id', 'name', 'email']),
                    'status' => $application->status,
                    'created_at' => $application->created_at?->toIso8601String(),
                ]),
            'filters' => $request->only(['status']),
        ]);
    }

    public function show(InstitutionApplication $institutionApplication): Response
    {
        $this->authorize('view', $institutionApplication);

        $institutionApplication->load(['user', 'reviewer', 'organization']);

        return Inertia::render('Admin/Applications/InstitutionShow', [
            'application' => [
                ...$institutionApplication->only([
                    'id', 'organization_name', 'type', 'registration_number', 'address', 'district',
                    'contact_email', 'contact_phone', 'website', 'description',
                    'status', 'review_notes', 'reviewed_at', 'created_at',
                ]),
                'has_document' => $institutionApplication->document_path !== null,
                'applicant' => $institutionApplication->user->only(['id', 'name', 'email', 'phone']),
                'reviewer' => $institutionApplication->reviewer?->only(['id', 'name']),
                'organization' => $institutionApplication->organization?->only(['id', 'name', 'slug']),
            ],
        ]);
    }

    public function review(
        ReviewInstitutionApplicationRequest $request,
        InstitutionApplication $institutionApplication,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('review', $institutionApplication);

        $decision = $request->validated('decision');
        $organization = null;

        DB::transaction(function () use ($request, $institutionApplication, $decision, &$organization) {
            if ($decision === InstitutionApplication::STATUS_APPROVED) {
                $organization = Organization::create([
                    'owner_user_id' => $institutionApplication->user_id,
                    'name' => $institutionApplication->organization_name,
                    'slug' => $this->uniqueSlug($institutionApplication->organization_name),
                    'type' => $institutionApplication->type,
                    'status' => Organization::STATUS_ACTIVE,
                    'registration_number' => $institutionApplication->registration_number,
                    'email' => $institutionApplication->contact_email,
                    'phone' => $institutionApplication->contact_phone,
                    'website' => $institutionApplication->website,
                    'address' => $institutionApplication->address,
                    'district' => $institutionApplication->district,
                    'description' => $institutionApplication->description,
                    'description_en' => $institutionApplication->description,
                    'verification_status' => 'verified',
                    'verified_at' => now(),
                    'verified_by' => $request->user()->id,
                    'is_public' => true,
                ]);

                $organization->members()->attach($institutionApplication->user_id, [
                    'membership_role' => 'owner',
                    'status' => 'active',
                ]);

                $institutionApplication->user->assignRole(Roles::INSTITUTION_OWNER);
                $service = app(InstitutionService::class);
                $service->ensureSystemRoles($organization);
                $service->assignFreeTrial($organization);
            }

            $institutionApplication->forceFill([
                'status' => $decision,
                'organization_id' => $organization?->id,
                'reviewer_id' => $request->user()->id,
                'review_notes' => $request->validated('review_notes'),
                'reviewed_at' => now(),
            ])->save();
        });

        $institutionApplication->user->notify(new MarketplaceNotification(
            'Institution application update',
            $decision === InstitutionApplication::STATUS_APPROVED
                ? "{$institutionApplication->organization_name} was approved and verified. A Free trial subscription is active."
                : "{$institutionApplication->organization_name} was not approved.",
            $organization ? route('institution.org.dashboard', $organization->slug)
                : route('institution.dashboard')
        ));

        $audit->log(
            $decision === InstitutionApplication::STATUS_APPROVED
                ? 'institution-application.approved' : 'institution-application.rejected',
            $request->user(),
            $institutionApplication,
            ['status' => InstitutionApplication::STATUS_PENDING],
            [
                'status' => $decision,
                'organization_id' => $organization?->id,
                'applicant_id' => $institutionApplication->user_id,
            ],
        );

        return redirect()->route('admin.institution-applications.index')
            ->with('success', $decision === InstitutionApplication::STATUS_APPROVED
                ? 'Institution application approved. Organization created with the applicant as owner.'
                : 'Institution application rejected.');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'organization';
        $slug = $base;
        $suffix = 2;

        while (Organization::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
