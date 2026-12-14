<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\ExaminationSchedule;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Student view of every institution the SAME account belongs to. */
class MyInstitutionsController extends Controller
{
    public function index(Request $r): Response
    {
        $user = $r->user();
        $orgs = $user->activeOrganizations()->orderBy('name')->get()
            ->map(function (Organization $org) use ($user) {
                $records = AttendanceRecord::where('user_id', $user->id)
                    ->whereHas('session', fn ($q) => $q->where('organization_id', $org->id));
                $total = (clone $records)->count();

                return [
                    ...$org->only(['id', 'name', 'slug', 'type', 'district', 'province', 'logo_path']),
                    'membership_role' => $org->pivot->membership_role,
                    'groups' => $user->studentGroups()
                        ->where('student_groups.organization_id', $org->id)
                        ->get(['student_groups.id', 'student_groups.name_en', 'student_groups.code']),
                    'attendance_percent' => $total
                        ? round((clone $records)->whereIn('status', ['present', 'late'])->count() / $total * 100, 1)
                        : null,
                    'upcoming_schedules' => $org->schedules()
                        ->where('status', 'scheduled')->where('starts_at', '>=', now())
                        ->orderBy('starts_at')->limit(3)
                        ->get(['id', 'title', 'starts_at', 'venue', 'mode']),
                ];
            });

        return Inertia::render('Student/MyInstitutions', ['institutions' => $orgs]);
    }

    public function schedules(Request $r): Response
    {
        $user = $r->user();
        $orgIds = $user->activeOrganizations()->pluck('organizations.id');
        $groupIds = $user->studentGroups()->pluck('student_groups.id');
        $schedules = ExaminationSchedule::whereIn('organization_id', $orgIds)
            ->where(fn ($q) => $q->whereNull('student_group_id')
                ->orWhereIn('student_group_id', $groupIds))
            ->with(['organization:id,name,slug', 'group:id,name_en', 'test:id,title_en'])
            ->orderBy('starts_at')->get();

        return Inertia::render('Student/MySchedules', [
            'upcoming' => $schedules->filter(fn ($s) => $s->starts_at->gte(now()->startOfDay()))->values(),
            'past' => $schedules->filter(fn ($s) => $s->starts_at->lt(now()->startOfDay()))->values(),
        ]);
    }

    public function attendance(Request $r): Response
    {
        $user = $r->user();
        $records = AttendanceRecord::where('user_id', $user->id)
            ->with(['session:id,title,session_date,organization_id', 'session.organization:id,name'])
            ->latest('id')->limit(100)->get();
        $total = $records->count();

        return Inertia::render('Student/MyAttendance', [
            'records' => $records,
            'summary' => [
                'total' => $total,
                'present' => $records->whereIn('status', ['present', 'late'])->count(),
                'absent' => $records->where('status', 'absent')->count(),
                'percent' => $total
                    ? round($records->whereIn('status', ['present', 'late'])->count() / $total * 100, 1)
                    : null,
            ],
        ]);
    }
}
