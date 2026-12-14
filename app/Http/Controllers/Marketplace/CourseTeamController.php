<?php
namespace App\Http\Controllers\Marketplace;

use App\Domain\Identity\Roles;
use App\Domain\LMS\CourseProgressService;
use App\Domain\Marketplace\CourseWorkflowService;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\CourseInstructor;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\LearningActivity;
use App\Models\LessonProgress;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/** Course workflow, co-instructors, sections, students, announcements. */
class CourseTeamController extends Controller
{
    public function __construct(private AuditLogger $audit, private CourseWorkflowService $workflow,
        private CourseProgressService $progress) {}

    private function portal(Request $r): string
    {
        return str_starts_with($r->route()->getName() ?? '', 'teacher.') ? 'teacher' : 'admin';
    }

    // ---------- workflow ----------
    public function workflow(Request $r, Course $course)
    {
        $data = $r->validate([
            'action' => 'required|in:submit,start_review,approve,publish,reject,request_changes,unpublish,archive',
            'comment' => 'nullable|string|max:2000',
        ]);
        $user = $r->user(); $action = $data['action'];
        // Authorization per action; owner can never approve/publish own
        // course (Super Admin excepted via explicit check, Gate::before
        // alone must not allow self-approval).
        if (in_array($action, ['submit','unpublish','archive'], true)) {
            abort_unless($course->isOwner($user) || $user->isCentralAdmin()
                || $user->hasRole(Roles::ACADEMIC_MANAGER), 403);
        } elseif ($action === 'start_review') {
            abort_unless($user->can('review', $course) || $user->isSuperAdmin(), 403);
        } elseif ($action === 'approve' || $action === 'reject' || $action === 'request_changes') {
            abort_unless(($user->can('review', $course) && !$course->isOwner($user)) || $user->isSuperAdmin(), 403,
                'You cannot review your own course.');
        } elseif ($action === 'publish') {
            abort_unless(($user->can('publish', $course) && !$course->isOwner($user)) || $user->isSuperAdmin(), 403,
                'You cannot publish your own course. Academic approval is required.');
        }
        try {
            $this->workflow->transition($course, $action, $user, $data['comment'] ?? null);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        return back()->with('success', 'Course '.str_replace('_',' ', $course->fresh()->status).'.');
    }

    // ---------- co-instructors ----------
    public function storeInstructor(Request $r, Course $course)
    {
        $this->authorize('manageInstructors', $course);
        $data = $r->validate([
            'email' => 'required|email',
            'instructor_role' => 'required|in:co_instructor,assistant',
            'revenue_share_percent' => 'nullable|numeric|min:0|max:100',
            'can_edit' => 'boolean', 'can_manage_students' => 'boolean',
            'can_grade' => 'boolean', 'can_view_course_earnings' => 'boolean',
        ]);
        $invitee = User::where('email', $data['email'])->first();
        abort_unless($invitee, 422, 'No user with that email exists.');
        abort_unless($invitee->hasAnyRole(Roles::teacherRoles()), 422, 'Invitee must hold a teacher role.');
        abort_unless($invitee->teacherProfile?->isVerified(), 422, 'Invitee must be a verified teacher.');
        abort_if($course->instructors()->where('user_id', $invitee->id)
            ->whereIn('status', ['invited','active'])->exists(), 422, 'That teacher is already on this course.');

        $isAssistant = $data['instructor_role'] === 'assistant';
        $instructor = CourseInstructor::updateOrCreate(
            ['course_id' => $course->id, 'user_id' => $invitee->id],
            ['instructor_role' => $data['instructor_role'],
             'revenue_share_percent' => $data['revenue_share_percent'] ?? 0,
             'can_edit' => $data['can_edit'] ?? !$isAssistant,
             'can_manage_students' => $data['can_manage_students'] ?? true,
             'can_grade' => $data['can_grade'] ?? true,
             'can_view_course_earnings' => $data['can_view_course_earnings'] ?? false,
             'status' => 'invited', 'invited_by' => $r->user()->id, 'responded_at' => null]);
        $invitee->notify(new MarketplaceNotification('Course instructor invitation',
            'You were invited as '.str_replace('_',' ', $data['instructor_role']).' on "'.$course->title_en.'".',
            '/teacher/courses/'.$course->id));
        $this->audit->log('courses.instructor_invited', $r->user(), $course,
            null, ['user_id' => $invitee->id, 'role' => $data['instructor_role']]);
        return back()->with('success', 'Invitation sent to '.$invitee->name.'.');
    }

    public function updateInstructor(Request $r, Course $course, CourseInstructor $instructor)
    {
        $this->authorize('manageInstructors', $course);
        abort_unless($instructor->course_id === $course->id, 404);
        $data = $r->validate([
            'instructor_role' => 'sometimes|in:owner,co_instructor,assistant',
            'revenue_share_percent' => 'sometimes|numeric|min:0|max:100',
            'can_edit' => 'boolean', 'can_manage_students' => 'boolean',
            'can_grade' => 'boolean', 'can_view_course_earnings' => 'boolean',
        ]);
        $instructor->update($data);
        $this->audit->log('courses.instructor_updated', $r->user(), $course,
            null, ['user_id' => $instructor->user_id, ...$data]);
        return back()->with('success', 'Instructor updated. Shares total: '.$course->instructorShareTotal().'%.');
    }

    public function destroyInstructor(Request $r, Course $course, CourseInstructor $instructor)
    {
        $this->authorize('manageInstructors', $course);
        abort_unless($instructor->course_id === $course->id, 404);
        abort_if($instructor->instructor_role === 'owner', 422, 'The course owner cannot be removed.');
        $instructor->update(['status' => 'removed', 'responded_at' => now()]);
        $this->audit->log('courses.instructor_removed', $r->user(), $course,
            null, ['user_id' => $instructor->user_id]);
        return back()->with('success', 'Instructor removed.');
    }

    public function respondInvitation(Request $r, CourseInstructor $instructor)
    {
        abort_unless($instructor->user_id === $r->user()->id, 403);
        abort_unless($instructor->status === 'invited', 422, 'This invitation is no longer pending.');
        $data = $r->validate(['decision' => 'required|in:accept,decline']);
        $instructor->update(['status' => $data['decision'] === 'accept' ? 'active' : 'declined',
            'responded_at' => now()]);
        $this->audit->log('courses.instructor_'.$data['decision'].'ed', $r->user(),
            $instructor->course, null, ['instructor_id' => $instructor->id]);
        return back()->with('success', $data['decision'] === 'accept'
            ? 'Invitation accepted. You are now on the course team.' : 'Invitation declined.');
    }

    public function invitations(Request $r)
    {
        $rows = CourseInstructor::where('user_id', $r->user()->id)->where('status', 'invited')
            ->with(['course:id,title_en,title_ne,status','inviter:id,name'])->latest()->get()
            ->map(fn ($i) => ['id' => $i->id, 'instructor_role' => $i->instructor_role,
                'revenue_share_percent' => $i->revenue_share_percent,
                'course' => $i->course?->only(['id','title_en','title_ne','status']),
                'inviter' => $i->inviter?->only(['id','name']),
                'created_at' => $i->created_at?->toIso8601String()])->values();
        return Inertia::render('Teacher/Invitations', ['invitations' => $rows]);
    }

    // ---------- sections (curriculum builder) ----------
    public function storeSection(Request $r, Course $course)
    {
        $this->authorize('update', $course);
        $data = $r->validate(['title_en' => 'required|string|max:255', 'title_ne' => 'required|string|max:255',
            'description_en' => 'nullable|string', 'description_ne' => 'nullable|string',
            'is_published' => 'boolean']);
        $data['sort_order'] = (int) $course->sections()->max('sort_order') + 1;
        $section = $course->sections()->create($data);
        $this->audit->log('courses.section_created', $r->user(), $course, null, ['section_id' => $section->id]);
        return back()->with('success', 'Section added.');
    }

    public function updateSection(Request $r, Course $course, CourseSection $section)
    {
        $this->authorize('update', $course);
        abort_unless($section->course_id === $course->id, 404);
        $data = $r->validate(['title_en' => 'required|string|max:255', 'title_ne' => 'required|string|max:255',
            'description_en' => 'nullable|string', 'description_ne' => 'nullable|string',
            'is_published' => 'boolean', 'sort_order' => 'nullable|integer']);
        $section->update($data);
        return back()->with('success', 'Section saved.');
    }

    public function destroySection(Request $r, Course $course, CourseSection $section)
    {
        $this->authorize('update', $course);
        abort_unless($section->course_id === $course->id, 404);
        $section->lessons()->update(['course_section_id' => null]);
        $section->delete();
        return back()->with('success', 'Section deleted. Its lessons were kept (unsectioned).');
    }

    public function moveSection(Request $r, Course $course, CourseSection $section)
    {
        $this->authorize('update', $course);
        abort_unless($section->course_id === $course->id, 404);
        $data = $r->validate(['direction' => 'required|in:up,down']);
        $this->swapOrder($course->sections()->get(), $section, $data['direction']);
        return back()->with('success', 'Section moved.');
    }

    public function moveLesson(Request $r, Course $course, \App\Models\CourseLesson $lesson)
    {
        $this->authorize('update', $course);
        abort_unless($lesson->course_id === $course->id, 404);
        $data = $r->validate(['direction' => 'required|in:up,down']);
        $siblings = $course->lessons()
            ->where('course_section_id', $lesson->course_section_id)->get();
        $this->swapOrder($siblings, $lesson, $data['direction']);
        return back()->with('success', 'Lesson moved.');
    }

    private function swapOrder($items, $item, string $direction): void
    {
        $items = $items->values();
        $idx = $items->search(fn ($i) => $i->id === $item->id);
        $swapIdx = $direction === 'up' ? $idx - 1 : $idx + 1;
        if ($idx === false || $swapIdx < 0 || $swapIdx >= $items->count()) return;
        // Normalize to 1..n then swap, so ordering is always deterministic.
        foreach ($items as $n => $row) $row->forceFill(['sort_order' => $n + 1])->saveQuietly();
        $a = $items[$idx]; $b = $items[$swapIdx];
        [$a->sort_order, $b->sort_order] = [$b->sort_order, $a->sort_order];
        $a->saveQuietly(); $b->saveQuietly();
    }

    // ---------- students / progress ----------
    public function students(Request $r, Course $course)
    {
        $this->authorize('viewStudents', $course);
        $enrollments = $course->enrollments()->with('user:id,name,email')
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->latest('enrolled_at')->paginate(20)->withQueryString();
        $lessonIds = $course->publishedLessons()->pluck('id');
        $enrollments->getCollection()->transform(function ($e) use ($course, $lessonIds) {
            $quizTestIds = $course->publishedLessons()->where('lesson_type', 'quiz')
                ->whereNotNull('exam_test_id')->pluck('exam_test_id');
            return [
                'id' => $e->id, 'user' => $e->user?->only(['id','name','email']),
                'status' => $e->status, 'progress_percent' => (float) $e->progress_percent,
                'enrolled_at' => $e->enrolled_at?->toIso8601String(),
                'lessons_completed' => LessonProgress::where('user_id', $e->user_id)
                    ->whereIn('course_lesson_id', $lessonIds)->where('status', 'completed')->count(),
                'lessons_total' => $lessonIds->count(),
                'assignment_average' => $this->assignmentAverage($course, $e->user_id),
                'quiz_attempts' => $quizTestIds->isEmpty() ? 0 : ExamAttempt::where('user_id', $e->user_id)
                    ->whereIn('exam_test_id', $quizTestIds)->count(),
                'last_activity_at' => LearningActivity::where('user_id', $e->user_id)
                    ->max('occurred_at'),
            ];
        });
        return Inertia::render('LMS/CourseStudents', [
            'portal' => $this->portal($r),
            'course' => $course->only(['id','title_en','title_ne','status']),
            'students' => $enrollments, 'filters' => $r->only(['status']),
            'canManageStudents' => $r->user()->can('manageStudents', $course),
        ]);
    }

    private function assignmentAverage(Course $course, int $userId): ?float
    {
        $rows = \App\Models\AssignmentSubmission::where('user_id', $userId)
            ->where('status', 'graded')
            ->whereHas('assignment', fn ($q) => $q->where('course_id', $course->id))
            ->with('assignment:id,max_marks')->get();
        if ($rows->isEmpty()) return null;
        return round($rows->avg(fn ($s) => $s->assignment->max_marks > 0
            ? (float) $s->marks / (float) $s->assignment->max_marks * 100 : 0), 1);
    }

    public function removeStudent(Request $r, Course $course, Enrollment $enrollment)
    {
        $this->authorize('manageStudents', $course);
        abort_unless($enrollment->course_id === $course->id, 404);
        $enrollment->update(['status' => 'cancelled']);
        $this->audit->log('courses.student_removed', $r->user(), $course,
            null, ['student_id' => $enrollment->user_id]);
        return back()->with('success', 'Enrollment cancelled.');
    }

    // ---------- announcements ----------
    public function storeAnnouncement(Request $r, Course $course)
    {
        abort_unless($r->user()->can('update', $course) || $r->user()->can('grade', $course), 403);
        $data = $r->validate(['title' => 'required|string|max:255', 'body' => 'required|string|max:5000']);
        $announcement = CourseAnnouncement::create([...$data, 'course_id' => $course->id,
            'author_id' => $r->user()->id, 'published_at' => now()]);
        foreach ($course->enrollments()->whereIn('status', ['active','completed'])->with('user')->get() as $e) {
            $e->user?->notify(new MarketplaceNotification('Course announcement: '.$data['title'],
                $course->title_en, '/student/courses/'.$course->id));
        }
        $this->audit->log('courses.announcement_created', $r->user(), $course,
            null, ['announcement_id' => $announcement->id]);
        return back()->with('success', 'Announcement posted and students notified.');
    }

    public function destroyAnnouncement(Request $r, Course $course, CourseAnnouncement $announcement)
    {
        abort_unless($announcement->course_id === $course->id, 404);
        abort_unless($announcement->author_id === $r->user()->id
            || $r->user()->can('update', $course), 403);
        $announcement->delete();
        return back()->with('success', 'Announcement deleted.');
    }
}
