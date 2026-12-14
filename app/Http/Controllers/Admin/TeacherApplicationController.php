<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewTeacherApplicationRequest;
use App\Models\TeacherApplication;
use App\Models\TeacherProfile;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TeacherApplicationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', TeacherApplication::class);

        return Inertia::render('Admin/Applications/TeacherIndex', [
            'applications' => TeacherApplication::with('user')
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->latest('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (TeacherApplication $application) => [
                    'id' => $application->id,
                    'applicant' => $application->user->only(['id', 'name', 'email']),
                    'preferred_type' => $application->preferred_type,
                    'qualification' => $application->qualification,
                    'subjects' => $application->subjects,
                    'status' => $application->status,
                    'created_at' => $application->created_at?->toIso8601String(),
                ]),
            'filters' => $request->only(['status']),
        ]);
    }

    public function show(TeacherApplication $teacherApplication): Response
    {
        $this->authorize('view', $teacherApplication);

        $teacherApplication->load(['user', 'reviewer']);

        return Inertia::render('Admin/Applications/TeacherShow', [
            'application' => [
                ...$teacherApplication->only([
                    'id', 'preferred_type', 'qualification', 'experience_years', 'subjects',
                    'bio', 'status', 'review_notes', 'reviewed_at', 'created_at',
                ]),
                'has_document' => $teacherApplication->document_path !== null,
                'applicant' => $teacherApplication->user->only(['id', 'name', 'email', 'phone']),
                'reviewer' => $teacherApplication->reviewer?->only(['id', 'name']),
            ],
        ]);
    }

    public function review(
        ReviewTeacherApplicationRequest $request,
        TeacherApplication $teacherApplication,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('review', $teacherApplication);

        $decision = $request->validated('decision');

        DB::transaction(function () use ($request, $teacherApplication, $decision) {
            $teacherApplication->forceFill([
                'status' => $decision,
                'reviewer_id' => $request->user()->id,
                'review_notes' => $request->validated('review_notes'),
                'reviewed_at' => now(),
            ])->save();

            if ($decision === TeacherApplication::STATUS_APPROVED) {
                $type = $request->validated('teacher_type') ?? $teacherApplication->preferred_type;
                $applicant = $teacherApplication->user;

                $role = Roles::forTeacherType($type);
                if ($role) $applicant->assignRole($role);

                TeacherProfile::updateOrCreate(
                    ['user_id' => $applicant->id],
                    [
                        'type' => $type,
                        'teacher_type' => $type,
                        'bio' => $teacherApplication->bio,
                        'bio_en' => $teacherApplication->bio,
                        'qualification' => $teacherApplication->qualification,
                        'experience_years' => $teacherApplication->experience_years,
                        'subjects' => $teacherApplication->subjects,
                        'is_verified' => true,
                        'verification_status' => 'verified',
                        'is_public' => true,
                        'verified_at' => now(),
                        'verified_by' => $request->user()->id,
                    ]
                );
            }
        });

        $audit->log(
            $decision === TeacherApplication::STATUS_APPROVED
                ? 'teacher-application.approved' : 'teacher-application.rejected',
            $request->user(),
            $teacherApplication,
            ['status' => TeacherApplication::STATUS_PENDING],
            [
                'status' => $decision,
                'teacher_type' => $request->validated('teacher_type') ?? $teacherApplication->preferred_type,
                'applicant_id' => $teacherApplication->user_id,
            ],
        );

        return redirect()->route('admin.teacher-applications.index')
            ->with('success', $decision === TeacherApplication::STATUS_APPROVED
                ? 'Teacher application approved. Teacher role and verified profile created.'
                : 'Teacher application rejected.');
    }
}
