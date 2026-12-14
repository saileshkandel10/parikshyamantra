<?php
namespace App\Http\Controllers\Teacher;

use App\Domain\Marketplace\EarningsService;
use App\Http\Controllers\Controller;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseInstructor;
use App\Models\Enrollment;
use App\Models\LiveClass;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Teacher dashboard — real marketplace numbers (Phase 7). */
class DashboardController extends Controller
{
    public function __invoke(Request $request, EarningsService $earnings): Response
    {
        $user = $request->user();
        $courseIds = Course::where(fn ($q) => $q->where('owner_user_id', $user->id)
            ->orWhere('teacher_id', $user->id)
            ->orWhereHas('activeInstructors', fn ($i) => $i->where('user_id', $user->id)))
            ->pluck('id');

        return Inertia::render('Teacher/Dashboard', [
            'teacherProfile' => $user->teacherProfile?->only([
                'type','teacher_type','headline','headline_en','bio','qualification',
                'experience_years','subjects','is_verified','verification_status',
                'verified_at','slug','is_public',
            ]),
            'organizations' => $user->activeOrganizations()->orderBy('name')->get()
                ->map(fn ($org) => ['id' => $org->id, 'name' => $org->name, 'slug' => $org->slug,
                    'type' => $org->type, 'status' => $org->status,
                    'membership_role' => $org->pivot->membership_role])->values(),
            'stats' => [
                'courses' => $courseIds->count(),
                'published_courses' => Course::whereIn('id', $courseIds)->where('status','published')->count(),
                'students' => Enrollment::whereIn('course_id', $courseIds)
                    ->whereIn('status',['active','completed'])->distinct('user_id')->count('user_id'),
                'pending_grading' => AssignmentSubmission::where('status','submitted')
                    ->whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))->count(),
                'pending_invitations' => CourseInstructor::where('user_id', $user->id)
                    ->where('status','invited')->count(),
                'earnings_available' => $user->can('earnings.view')
                    ? $earnings->balances($user)['available'] : null,
                'earnings_pending' => $user->can('earnings.view')
                    ? $earnings->balances($user)['pending'] : null,
            ],
            'upcomingLive' => LiveClass::whereIn('course_id', $courseIds)
                ->whereIn('status',['scheduled','live'])->where('ends_at','>=',now())
                ->with('course:id,title_en')->orderBy('starts_at')->limit(5)->get()
                ->map(fn ($c) => ['id' => $c->id, 'title_en' => $c->title_en,
                    'course' => $c->course?->only(['id','title_en']),
                    'starts_at' => $c->starts_at?->toIso8601String(), 'status' => $c->status])->values(),
            'myCourses' => Course::whereIn('id', $courseIds)
                ->withCount(['lessons','enrollments'])->latest('updated_at')->limit(6)->get()
                ->map(fn ($c) => [...$c->only(['id','title_en','title_ne','status','access_type','price','currency']),
                    'lessons_count' => $c->lessons_count, 'enrollments_count' => $c->enrollments_count])->values(),
        ]);
    }
}
