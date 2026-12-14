<?php
namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningActivity;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/** Assignments: instructor CRUD + grading queue, student submission. */
class AssignmentController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    private function portal(Request $r): string
    {
        return str_starts_with($r->route()->getName() ?? '', 'teacher.') ? 'teacher' : 'admin';
    }

    /** Courses the user teaches (owner or active instructor) / manages. */
    private function teachableCourses(Request $r)
    {
        $q = Course::query();
        if (!$r->user()->isCentralAdmin() && !$r->user()->hasRole('Academic Manager')) {
            $q->where(fn ($x) => $x->where('owner_user_id', $r->user()->id)
                ->orWhere('teacher_id', $r->user()->id)
                ->orWhereHas('activeInstructors', fn ($i) => $i->where('user_id', $r->user()->id)));
        }
        return $q;
    }

    public function index(Request $r)
    {
        $courseIds = $this->teachableCourses($r)->pluck('id');
        $assignments = Assignment::whereIn('course_id', $courseIds)
            ->with(['course:id,title_en','section:id,title_en'])
            ->withCount(['submissions',
                'submissions as ungraded_count' => fn ($q) => $q->where('status', 'submitted')])
            ->when($r->filled('course_id'), fn ($q) => $q->where('course_id', $r->course_id))
            ->latest()->paginate(15)->withQueryString();
        return Inertia::render('Teacher/Assignments', [
            'portal' => $this->portal($r), 'assignments' => $assignments,
            'courses' => $this->teachableCourses($r)->orderBy('title_en')->get(['id','title_en']),
            'filters' => $r->only(['course_id']),
        ]);
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'course_id' => 'required|exists:courses,id',
            'course_section_id' => 'nullable|exists:course_sections,id',
            'title_en' => 'required|string|max:255', 'title_ne' => 'required|string|max:255',
            'instructions_en' => 'nullable|string', 'instructions_ne' => 'nullable|string',
            'due_at' => 'nullable|date', 'max_marks' => 'required|numeric|min:1|max:10000',
            'allow_file' => 'boolean', 'allow_text' => 'boolean',
            'status' => 'required|in:draft,published',
        ]);
    }

    public function store(Request $r)
    {
        $data = $this->validated($r);
        $course = Course::findOrFail($data['course_id']);
        abort_unless($r->user()->can('update', $course) || $r->user()->can('grade', $course), 403);
        $assignment = Assignment::create([...$data, 'created_by' => $r->user()->id]);
        $this->audit->log('assignments.created', $r->user(), $course, null, ['assignment_id' => $assignment->id]);
        return back()->with('success', 'Assignment created.');
    }

    public function update(Request $r, Assignment $assignment)
    {
        $data = $this->validated($r);
        abort_unless($r->user()->can('update', $assignment->course)
            || $r->user()->can('grade', $assignment->course), 403);
        $assignment->update($data);
        return back()->with('success', 'Assignment saved.');
    }

    public function destroy(Request $r, Assignment $assignment)
    {
        abort_unless($r->user()->can('update', $assignment->course), 403);
        $assignment->delete();
        return back()->with('success', 'Assignment deleted.');
    }

    /** Grading queue for one assignment. */
    public function submissions(Request $r, Assignment $assignment)
    {
        abort_unless($r->user()->can('grade', $assignment->course), 403);
        $submissions = $assignment->submissions()->with('user:id,name,email')
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->latest('submitted_at')->paginate(20)->withQueryString();
        $submissions->getCollection()->transform(fn ($s) => [
            'id' => $s->id, 'user' => $s->user?->only(['id','name','email']),
            'text' => $s->text, 'has_file' => (bool) $s->file_path,
            'status' => $s->status, 'marks' => $s->marks, 'feedback' => $s->feedback,
            'submitted_at' => $s->submitted_at?->toIso8601String(),
            'graded_at' => $s->graded_at?->toIso8601String(),
        ]);
        return Inertia::render('Teacher/AssignmentSubmissions', [
            'portal' => $this->portal($r),
            'assignment' => [...$assignment->only(['id','title_en','title_ne','max_marks','due_at','status']),
                'course' => $assignment->course->only(['id','title_en'])],
            'submissions' => $submissions, 'filters' => $r->only(['status']),
        ]);
    }

    public function grade(Request $r, AssignmentSubmission $submission)
    {
        $assignment = $submission->assignment;
        abort_unless($r->user()->can('grade', $assignment->course), 403);
        $data = $r->validate([
            'marks' => 'required|numeric|min:0|max:'.$assignment->max_marks,
            'feedback' => 'nullable|string|max:5000',
            'return_only' => 'boolean',
        ]);
        $submission->update([
            'marks' => $data['marks'], 'feedback' => $data['feedback'] ?? null,
            'status' => !empty($data['return_only']) ? 'returned' : 'graded',
            'graded_by' => $r->user()->id, 'graded_at' => now(),
        ]);
        $submission->user?->notify(new MarketplaceNotification('Assignment graded',
            'Your submission for "'.$assignment->title_en.'" was graded: '
                .$data['marks'].' / '.$assignment->max_marks.'.',
            '/student/courses/'.$assignment->course_id));
        $this->audit->log('assignments.graded', $r->user(), $assignment->course,
            null, ['submission_id' => $submission->id, 'marks' => $data['marks']]);
        return back()->with('success', 'Submission graded.');
    }

    public function downloadSubmission(Request $r, AssignmentSubmission $submission)
    {
        abort_unless($submission->user_id === $r->user()->id
            || $r->user()->can('grade', $submission->assignment->course), 403);
        abort_unless($submission->file_path
            && Storage::disk('private')->exists($submission->file_path), 404);
        return Storage::disk('private')->download($submission->file_path);
    }

    // ---------- student ----------
    public function submit(Request $r, Course $course, Assignment $assignment)
    {
        abort_unless($assignment->course_id === $course->id && $assignment->status === 'published', 404);
        abort_unless(Enrollment::where('user_id', $r->user()->id)->where('course_id', $course->id)
            ->whereIn('status', ['active','completed'])->exists(), 403, 'Enroll in this course first.');
        $existing = AssignmentSubmission::where('assignment_id', $assignment->id)
            ->where('user_id', $r->user()->id)->first();
        abort_if($existing && $existing->status === 'graded', 422, 'This assignment is already graded.');
        abort_if($assignment->due_at && now()->gt($assignment->due_at) && !$existing,
            422, 'The submission deadline has passed.');

        $data = $r->validate([
            'text' => 'nullable|string|max:20000',
            'file' => 'nullable|file|max:20480|mimes:pdf,doc,docx,ppt,pptx,txt,zip,jpg,jpeg,png',
        ]);
        abort_if(!$assignment->allow_text && !empty($data['text']), 422, 'Text submissions are not allowed.');
        abort_if(!$assignment->allow_file && $r->hasFile('file'), 422, 'File submissions are not allowed.');
        abort_if(empty($data['text']) && !$r->hasFile('file') && empty($existing?->file_path),
            422, 'Write an answer or attach a file.');

        $path = $existing?->file_path;
        if ($r->hasFile('file')) {
            if ($path) Storage::disk('private')->delete($path);
            $path = $r->file('file')->store('assignments/'.$assignment->id, 'private');
        }
        $submission = AssignmentSubmission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'user_id' => $r->user()->id],
            ['text' => $data['text'] ?? $existing?->text, 'file_path' => $path,
             'submitted_at' => now(), 'status' => 'submitted',
             'marks' => null, 'feedback' => null, 'graded_by' => null, 'graded_at' => null]);
        LearningActivity::record($r->user(), 'assignment_submitted', $assignment, ['course_id' => $course->id]);
        return back()->with('success', 'Assignment submitted.');
    }
}
