<?php
namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningActivity;
use App\Models\LiveClass;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Live classes: teacher CRUD, enrolled-only join window. */
class LiveClassController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    private function portal(Request $r): string
    {
        return str_starts_with($r->route()->getName() ?? '', 'teacher.') ? 'teacher' : 'admin';
    }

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
        $classes = LiveClass::whereIn('course_id', $courseIds)
            ->with(['course:id,title_en','host:id,name'])
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->orderBy('starts_at')->paginate(15)->withQueryString();
        // Host/team may see meeting URL in management view only.
        $classes->getCollection()->transform(fn ($c) => $this->serialize($c, true));
        return Inertia::render('Teacher/LiveClasses', [
            'portal' => $this->portal($r), 'liveClasses' => $classes,
            'courses' => $this->teachableCourses($r)->orderBy('title_en')->get(['id','title_en']),
            'filters' => $r->only(['status']),
        ]);
    }

    public function serialize(LiveClass $c, bool $withMeeting = false): array
    {
        return [
            'id' => $c->id, 'course_id' => $c->course_id,
            'course' => $c->course?->only(['id','title_en']),
            'host' => $c->host?->only(['id','name']),
            'title_en' => $c->title_en, 'title_ne' => $c->title_ne,
            'description_en' => $c->description_en, 'description_ne' => $c->description_ne,
            'starts_at' => $c->starts_at?->toIso8601String(),
            'ends_at' => $c->ends_at?->toIso8601String(),
            'status' => $c->status, 'recording_url' => $c->recording_url,
            'join_open' => $c->joinWindowOpen(),
            ...($withMeeting ? ['meeting_url' => $c->meeting_url] : []),
        ];
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'course_id' => 'required|exists:courses,id',
            'title_en' => 'required|string|max:255', 'title_ne' => 'required|string|max:255',
            'description_en' => 'nullable|string', 'description_ne' => 'nullable|string',
            'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at',
            'meeting_url' => 'required|url|max:1024',
            'recording_url' => 'nullable|url|max:1024',
        ]);
    }

    public function store(Request $r)
    {
        $data = $this->validated($r);
        $course = Course::findOrFail($data['course_id']);
        abort_unless($r->user()->can('update', $course) || $r->user()->can('grade', $course), 403);
        $live = LiveClass::create([...$data, 'host_user_id' => $r->user()->id, 'status' => 'scheduled']);
        foreach ($course->enrollments()->whereIn('status', ['active','completed'])->with('user')->get() as $e) {
            $e->user?->notify(new MarketplaceNotification('Live class scheduled',
                $live->title_en.' · '.$course->title_en.' · '.$live->starts_at->format('d M Y, h:i A'),
                '/student/courses/'.$course->id));
        }
        $this->audit->log('live-classes.created', $r->user(), $course, null, ['live_class_id' => $live->id]);
        return back()->with('success', 'Live class scheduled and students notified.');
    }

    public function update(Request $r, LiveClass $liveClass)
    {
        abort_unless($r->user()->can('update', $liveClass->course)
            || $liveClass->host_user_id === $r->user()->id, 403);
        $liveClass->update($this->validated($r));
        return back()->with('success', 'Live class saved.');
    }

    public function destroy(Request $r, LiveClass $liveClass)
    {
        abort_unless($r->user()->can('update', $liveClass->course)
            || $liveClass->host_user_id === $r->user()->id, 403);
        $liveClass->delete();
        return back()->with('success', 'Live class deleted.');
    }

    public function transition(Request $r, LiveClass $liveClass)
    {
        abort_unless($r->user()->can('update', $liveClass->course)
            || $liveClass->host_user_id === $r->user()->id, 403);
        $data = $r->validate(['action' => 'required|in:start,complete,cancel',
            'recording_url' => 'nullable|url|max:1024']);
        $to = ['start' => 'live', 'complete' => 'completed', 'cancel' => 'cancelled'][$data['action']];
        $liveClass->update(['status' => $to,
            'recording_url' => $data['recording_url'] ?? $liveClass->recording_url]);
        $this->audit->log('live-classes.'.$data['action'], $r->user(), $liveClass->course,
            null, ['live_class_id' => $liveClass->id]);
        return back()->with('success', 'Live class '.str_replace('_',' ', $to).'.');
    }

    /** Student join: enrolled only, inside the join window. URL never in page payloads. */
    public function join(Request $r, LiveClass $liveClass)
    {
        $enrolled = Enrollment::where('user_id', $r->user()->id)
            ->where('course_id', $liveClass->course_id)
            ->whereIn('status', ['active','completed'])->exists();
        $isTeam = $liveClass->host_user_id === $r->user()->id
            || $r->user()->can('update', $liveClass->course);
        abort_unless($enrolled || $isTeam, 403, 'Enroll in this course to join the live class.');
        abort_unless($liveClass->joinWindowOpen() || $isTeam, 403,
            'The join window opens 15 minutes before the class starts.');
        LearningActivity::record($r->user(), 'live_class_joined', $liveClass,
            ['course_id' => $liveClass->course_id]);
        $this->audit->log('live-classes.joined', $r->user(), $liveClass->course,
            null, ['live_class_id' => $liveClass->id]);
        return redirect()->away($liveClass->meeting_url);
    }

    public function recording(Request $r, LiveClass $liveClass)
    {
        $enrolled = Enrollment::where('user_id', $r->user()->id)
            ->where('course_id', $liveClass->course_id)
            ->whereIn('status', ['active','completed'])->exists();
        abort_unless($enrolled || $r->user()->can('update', $liveClass->course), 403);
        abort_unless($liveClass->status === 'completed' && $liveClass->recording_url, 404,
            'No recording is available yet.');
        return redirect()->away($liveClass->recording_url);
    }
}
