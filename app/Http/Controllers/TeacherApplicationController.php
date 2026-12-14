<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Roles;
use App\Http\Requests\Applications\TeacherApplicationRequest;
use App\Models\TeacherApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeacherApplicationController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Applications/Teacher', [
            'application' => $user->teacherApplications()->latest('id')->first()?->only([
                'id', 'preferred_type', 'qualification', 'experience_years', 'subjects',
                'bio', 'status', 'review_notes', 'reviewed_at', 'created_at',
            ]),
            'isTeacher' => $user->hasAnyRole(Roles::teacherRoles()),
            'teacherProfile' => $user->teacherProfile?->only([
                'type', 'teacher_type', 'headline', 'qualification', 'experience_years', 'subjects', 'is_verified', 'verification_status', 'verified_at', 'slug',
            ]),
        ]);
    }

    public function store(TeacherApplicationRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->teacherApplications()->where('status', TeacherApplication::STATUS_PENDING)->exists()) {
            throw ValidationException::withMessages([
                'preferred_type' => 'You already have a pending teacher application.',
            ]);
        }

        $documentPath = $request->hasFile('document')
            ? $request->file('document')->store('applications/teacher', 'private')
            : null;

        TeacherApplication::create([
            'user_id' => $user->id,
            'preferred_type' => $request->validated('preferred_type'),
            'qualification' => $request->validated('qualification'),
            'experience_years' => $request->validated('experience_years'),
            'subjects' => $request->validated('subjects'),
            'bio' => $request->validated('bio'),
            'document_path' => $documentPath,
            'status' => TeacherApplication::STATUS_PENDING,
        ]);

        return back()->with('success', 'Teacher application submitted. We will review it and notify you.');
    }
}
