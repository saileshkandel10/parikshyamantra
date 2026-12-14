<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Roles;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExamTest;
use App\Models\ExaminationCategory;
use App\Models\InstitutionApplication;
use App\Models\Organization;
use App\Models\TeacherApplication;
use App\Models\User;
use App\Models\Course;
use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin dashboard (Phase 3): real counts only. Courses, tests and revenue
 * modules do not exist yet, so they report an honest 0 with a
 * "not yet available" note — never invented numbers. Sensitive cards are
 * permission-gated (null = hidden in the UI).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $canUsers = $user->can('users.view');
        $canDirectory = $user->can('directory.view') || $user->can('examinations.view');
        $canFinance = $user->can('finance.view');
        $pendingTeacher = $user->can('teacher-applications.review')
            ? TeacherApplication::where('status', TeacherApplication::STATUS_PENDING)->count() : null;
        $pendingInstitution = $user->can('institution-applications.review')
            ? InstitutionApplication::where('status', InstitutionApplication::STATUS_PENDING)->count() : null;

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'students' => $canUsers ? User::role(Roles::STUDENT)->count() : null,
                'teachers' => $canUsers
                    ? User::whereHas('roles', fn ($q) => $q->whereIn('name', Roles::teacherPortal()))->count()
                    : null,
                'institutions' => $user->can('organizations.view') ? Organization::count() : null,
                'examinations' => $canDirectory ? Examination::count() : null,
                // Courses real since Phase 6; revenue = paid orders sum.
                'courses' => $user->can('courses.view') ? Course::count() : null,
                'tests' => $user->can('tests.view') ? ExamTest::count() : null,
                'revenue' => $canFinance ? (float) Order::where('status','paid')->sum('amount') : null,
                'pending_approvals' => [
                    'teacher' => $pendingTeacher,
                    'institution' => $pendingInstitution,
                    'total' => ($pendingTeacher === null && $pendingInstitution === null)
                        ? null : (int) $pendingTeacher + (int) $pendingInstitution,
                ],
                'suspended_users' => $canUsers
                    ? User::where('status', User::STATUS_SUSPENDED)->count() : null,
            ],
            'breakdowns' => [
                'examinations_by_category' => $canDirectory
                    ? ExaminationCategory::query()
                        ->withCount('examinations')
                        ->orderByDesc('examinations_count')->orderBy('sort_order')
                        ->limit(8)->get()
                        ->map(fn ($c) => ['label' => $c->name_en, 'value' => $c->examinations_count])
                        ->values()->all()
                    : null,
                'users_by_group' => $canUsers ? [
                    ['label' => 'Students', 'value' => User::role(Roles::STUDENT)->count()],
                    ['label' => 'Teachers', 'value' => User::whereHas('roles', fn ($q) => $q->whereIn('name', Roles::teacherPortal()))->count()],
                    ['label' => 'Institution users', 'value' => User::whereHas('roles', fn ($q) => $q->whereIn('name', Roles::institutionPortal()))->count()],
                    ['label' => 'Platform staff', 'value' => User::whereHas('roles', fn ($q) => $q->whereIn('name', Roles::adminPortal()))->count()],
                ] : null,
            ],
            'recent_activity' => $user->can('audit.view')
                ? AuditLog::with('actor:id,name')->latest('id')->limit(8)->get()
                    ->map(fn (AuditLog $log) => [
                        'id' => $log->id,
                        'action' => $log->action,
                        'actor' => $log->actor?->name,
                        'created_at' => $log->created_at?->toIso8601String(),
                    ])->values()->all()
                : null,
        ]);
    }
}
