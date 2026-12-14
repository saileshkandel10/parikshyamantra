<?php
namespace App\Http\Controllers\Student;

use App\Domain\LMS\CourseProgressService;
use App\Domain\Student\RecommendationService;
use App\Domain\Student\StudentAnalyticsService;
use App\Http\Controllers\Controller;
use App\Models\Bookmark;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamLevel;
use App\Models\ExamTest;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\LearningActivity;
use App\Models\LessonProgress;
use App\Models\Order;
use App\Models\StudentExamGoal;
use App\Models\StudyMaterial;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/** Phase 6 student portal — every number from real DB records. */
class PortalController extends Controller
{
    public function __construct(
        private StudentAnalyticsService $analytics,
        private RecommendationService $recommendations,
        private CourseProgressService $progress,
    ) {}

    // ---------- serializers ----------
    private function bookmarkedIds(Request $r, string $type): array
    {
        return Bookmark::where('user_id',$r->user()->id)->where('bookmarkable_type',$type)
            ->pluck('bookmarkable_id')->map(fn($i)=>(int)$i)->all();
    }

    private function testCard(Request $r, ExamTest $t, array $bookmarked=[]): array
    {
        $used = ExamAttempt::where('user_id',$r->user()->id)->where('exam_test_id',$t->id)->count();
        $inProgress = ExamAttempt::where('user_id',$r->user()->id)->where('exam_test_id',$t->id)
            ->where('status','in_progress')->value('id');
        return [
            'id'=>$t->id,'title_en'=>$t->title_en,'title_ne'=>$t->title_ne,'test_type'=>$t->test_type ?? 'mock',
            'access_type'=>$t->access_type,'price'=>$t->price,'currency'=>$t->currency,
            'duration_minutes'=>$t->duration_minutes,'total_marks'=>$t->total_marks,
            'question_count'=>$t->test_questions_count ?? $t->testQuestions()->count(),
            'examination'=>$t->examination?->only(['id','name_en','name_ne']),
            'category'=>$t->category?->only(['id','name_en','name_ne']),
            'starts_at'=>$t->starts_at?->toIso8601String(),'ends_at'=>$t->ends_at?->toIso8601String(),
            'available'=>$t->isAvailableNow(),'attempts_used'=>$used,
            'attempts_remaining'=>$t->max_attempts===null?null:max(0,$t->max_attempts-$used),
            'in_progress_attempt_id'=>$inProgress,
            'bookmarked'=>in_array($t->id,$bookmarked,true),
        ];
    }

    private function courseCard(Request $r, Course $c, array $bookmarked=[], ?Enrollment $enrollment=null): array
    {
        $lessons = $c->publishedLessons;
        $done = 0;
        if ($enrollment && $lessons->isNotEmpty()) {
            $done = LessonProgress::where('user_id',$r->user()->id)
                ->whereIn('course_lesson_id',$lessons->pluck('id'))->where('status','completed')->count();
        }
        $next = null;
        if ($enrollment) {
            $completedIds = LessonProgress::where('user_id',$r->user()->id)
                ->whereIn('course_lesson_id',$lessons->pluck('id'))->where('status','completed')
                ->pluck('course_lesson_id')->all();
            $next = $lessons->first(fn($l)=>!in_array($l->id,$completedIds,true));
        }
        return [
            'id'=>$c->id,'slug'=>$c->slug,'title_en'=>$c->title_en,'title_ne'=>$c->title_ne,
            'description_en'=>$c->description_en,'level'=>$c->level,'language_mode'=>$c->language_mode,
            'access_type'=>$c->access_type,'price'=>$c->price,'currency'=>$c->currency,
            'examination'=>$c->examination?->only(['id','name_en']),
            'category'=>$c->category?->only(['id','name_en']),
            'subject'=>$c->subject?->only(['id','name_en']),
            'teacher'=>$c->teacher?->only(['id','name']),
            'instructors'=>$c->relationLoaded('activeInstructors')
                ? $c->activeInstructors->map(fn($i)=>[
                    'name'=>$i->user?->name,'role'=>$i->instructor_role,
                    'slug'=>($i->user?->teacherProfile?->verification_status==='verified'
                        && $i->user?->teacherProfile?->is_public)
                        ? $i->user->teacherProfile->slug : null])->values() : [],
            'lessons_count'=>$lessons->count(),'completed_lessons'=>$done,
            'progress_percent'=>$enrollment ? (float)$enrollment->progress_percent : null,
            'enrollment_status'=>$enrollment?->status,
            'next_lesson'=>$next ? ['id'=>$next->id,'title_en'=>$next->title_en] : null,
            'bookmarked'=>in_array($c->id,$bookmarked,true),
            'certificate_enabled'=>(bool)$c->certificate_enabled,
        ];
    }

    private function materialCard(Request $r, StudyMaterial $m, array $bookmarked=[]): array
    {
        return [
            'id'=>$m->id,'title_en'=>$m->title_en,'title_ne'=>$m->title_ne,
            'description_en'=>$m->description_en,'material_type'=>$m->material_type,
            'access'=>$m->effectiveAccessLevel(),'access_level'=>$m->effectiveAccessLevel(),'slug'=>$m->slug,'download_count'=>$m->download_count,
            'has_file'=>(bool)$m->file_path,'external_url'=>$m->external_url,
            'examination'=>$m->examination?->only(['id','name_en']),
            'subject'=>$m->subject?->only(['id','name_en']),
            'topic'=>$m->topic?->only(['id','name_en']),
            'course'=>$m->course?->only(['id','title_en']),
            'can_download'=>$r->user()->can('download',$m),
            'bookmarked'=>in_array($m->id,$bookmarked,true),
        ];
    }

    private function visibleTests(Request $r)
    {
        $orgs = $r->user()->activeOrganizations()->pluck('organizations.id');
        return ExamTest::where('status','published')->whereNotNull('published_version_id')
            ->where(fn($q)=>$q->where('visibility','platform')
                ->orWhere(fn($o)=>$o->where('visibility','organization')->whereIn('organization_id',$orgs)));
    }

    private function goals(Request $r)
    {
        return StudentExamGoal::where('user_id',$r->user()->id)
            ->with(['examination:id,name_en,name_ne,examination_category_id','category:id,name_en,name_ne','level:id,name_en,examination_id'])
            ->orderByDesc('is_primary')->orderBy('id')->get();
    }

    // ---------- dashboard ----------
    public function dashboard(Request $r)
    {
        $user = $r->user();
        $summary = $this->analytics->summary($user);
        $goals = $this->goals($r);
        $bookmarkedTests = $this->bookmarkedIds($r,'exam_test');
        $bookmarkedCourses = $this->bookmarkedIds($r,'course');
        $bookmarkedMaterials = $this->bookmarkedIds($r,'study_material');

        $enrollments = Enrollment::where('user_id',$user->id)->whereIn('status',['active','completed'])
            ->with(['course.publishedLessons','course.examination:id,name_en','course.category:id,name_en','course.subject:id,name_en','course.teacher:id,name'])
            ->latest('enrolled_at')->limit(6)->get()
            ->filter(fn($e)=>$e->course)
            ->map(fn($e)=>$this->courseCard($r,$e->course,$bookmarkedCourses,$e))->values();

        // Upcoming = goal-matched (or all if no goals) published tests whose
        // window is open now or starts in the future, attempts remaining.
        $examIds = $goals->pluck('examination_id')->filter()->all();
        $catIds = $goals->pluck('examination_category_id')->filter()->all();
        $upcoming = $this->visibleTests($r)
            ->when($goals->isNotEmpty(), fn($q)=>$q->where(fn($x)=>$x
                ->whereIn('examination_id',$examIds ?: [0])
                ->orWhereIn('examination_category_id',$catIds ?: [0])))
            ->where(fn($q)=>$q->whereNull('ends_at')->orWhere('ends_at','>=',now()))
            ->with(['examination:id,name_en','category:id,name_en'])->withCount('testQuestions')
            ->orderByRaw('starts_at is null')->orderBy('starts_at')->limit(6)->get()
            ->map(fn($t)=>$this->testCard($r,$t,$bookmarkedTests))
            ->filter(fn($t)=>$t['attempts_remaining']===null || $t['attempts_remaining']>0 || $t['in_progress_attempt_id'])
            ->values();

        $rec = $this->recommendations->forUser($user,4);
        $recommended = [
            'courses'=>collect($rec['courses'])->map(fn($x)=>[
                ...$this->courseCard($r,$x['item']->loadMissing(['publishedLessons','examination:id,name_en','category:id,name_en','subject:id,name_en','teacher:id,name']),$bookmarkedCourses),
                'reason'=>$x['reason']])->values(),
            'tests'=>collect($rec['tests'])->map(fn($x)=>[
                ...$this->testCard($r,$x['item']->loadMissing(['examination:id,name_en','category:id,name_en']),$bookmarkedTests),
                'reason'=>$x['reason']])->values(),
            'materials'=>collect($rec['materials'])->map(fn($x)=>[
                ...$this->materialCard($r,$x['item']->loadMissing(['examination:id,name_en','subject:id,name_en','topic:id,name_en','course:id,title_en']),$bookmarkedMaterials),
                'reason'=>$x['reason']])->values(),
        ];

        return Inertia::render('Student/Dashboard',[
            'summary'=>[...$summary,'upcoming_exams'=>$upcoming->count()],
            'goals'=>$goals->map(fn($g)=>[
                'id'=>$g->id,'label'=>$g->label(),'is_primary'=>(bool)$g->is_primary,
                'target_date'=>$g->target_date?->format('Y-m-d'),
                'examination'=>$g->examination?->only(['id','name_en']),
                'category'=>$g->category?->only(['id','name_en']),
                'level'=>$g->level?->only(['id','name_en']),
            ])->values(),
            'enrolledCourses'=>$enrollments,
            'upcomingExams'=>$upcoming,
            'recentActivities'=>$this->activityList($user,8),
            'recommended'=>$recommended,
            'weakTopics'=>array_slice($this->analytics->weakTopics($user),0,3),
            'notifications'=>$this->notificationList($user,5),
            'unreadNotifications'=>$user->unreadNotifications()->count(),
            'organizations'=>$user->activeOrganizations()->orderBy('name')->get()
                ->map(fn($o)=>['id'=>$o->id,'name'=>$o->name,'type'=>$o->type,'membership_role'=>$o->pivot->membership_role])->values(),
            'phoneVerified'=>$user->phone_verified_at!==null,
            'hasPhone'=>$user->phone!==null,
        ]);
    }

    private function activityList($user,int $limit)
    {
        return LearningActivity::where('user_id',$user->id)->latest('occurred_at')->latest('id')
            ->limit($limit)->get()->map(fn($a)=>[
                'id'=>$a->id,'type'=>$a->activity_type,'meta'=>$a->meta,
                'occurred_at'=>$a->occurred_at?->toIso8601String(),
            ])->values();
    }

    private function notificationList($user,int $limit)
    {
        return $user->notifications()->limit($limit)->get()->map(fn($n)=>[
            'id'=>$n->id,'type'=>class_basename($n->type),'data'=>$n->data,
            'read_at'=>$n->read_at?->toIso8601String(),
            'created_at'=>$n->created_at?->toIso8601String(),
        ])->values();
    }

    // ---------- goals / my examinations ----------
    public function myExaminations(Request $r)
    {
        $goals = $this->goals($r);
        $rec = $this->recommendations->forUser($r->user(),6);
        return Inertia::render('Student/MyExaminations',[
            'goals'=>$goals->map(fn($g)=>[
                'id'=>$g->id,'examination_id'=>$g->examination_id,'examination_category_id'=>$g->examination_category_id,
                'exam_level_id'=>$g->exam_level_id,'label'=>$g->label(),'is_primary'=>(bool)$g->is_primary,
                'target_date'=>$g->target_date?->format('Y-m-d'),
                'examination'=>$g->examination?->only(['id','name_en','name_ne']),
                'category'=>$g->category?->only(['id','name_en','name_ne']),
                'level'=>$g->level?->only(['id','name_en']),
            ])->values(),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')
                ->get(['id','name_en','name_ne','examination_category_id']),
            'categories'=>ExaminationCategory::where('is_active',true)->orderBy('sort_order')
                ->get(['id','name_en','name_ne','parent_id']),
            'levels'=>ExamLevel::where('is_active',true)->orderBy('name_en')
                ->get(['id','name_en','examination_id']),
            'recommended'=>[
                'courses'=>collect($rec['courses'])->map(fn($x)=>['id'=>$x['item']->id,'title_en'=>$x['item']->title_en,'reason'=>$x['reason']])->values(),
                'tests'=>collect($rec['tests'])->map(fn($x)=>['id'=>$x['item']->id,'title_en'=>$x['item']->title_en,'reason'=>$x['reason']])->values(),
                'materials'=>collect($rec['materials'])->map(fn($x)=>['id'=>$x['item']->id,'title_en'=>$x['item']->title_en,'reason'=>$x['reason']])->values(),
            ],
        ]);
    }

    public function storeGoal(Request $r)
    {
        $data = $r->validate([
            'examination_id'=>'nullable|exists:examinations,id',
            'examination_category_id'=>'nullable|exists:examination_categories,id',
            'exam_level_id'=>'nullable|exists:exam_levels,id',
            'target_date'=>'nullable|date|after_or_equal:today',
            'is_primary'=>'boolean',
        ]);
        abort_if(empty($data['examination_id']) && empty($data['examination_category_id']),
            422,'Select an examination or a category for your goal.');
        if (!empty($data['exam_level_id']) && !empty($data['examination_id'])) {
            abort_unless(ExamLevel::whereKey($data['exam_level_id'])
                ->where('examination_id',$data['examination_id'])->exists(),
                422,'That level does not belong to the selected examination.');
        }
        // Service-level dedupe (nullable columns make a DB unique unreliable).
        $exists = StudentExamGoal::where('user_id',$r->user()->id)
            ->where('examination_id',$data['examination_id'] ?? null)
            ->where('examination_category_id',$data['examination_category_id'] ?? null)
            ->where('exam_level_id',$data['exam_level_id'] ?? null)->exists();
        abort_if($exists,422,'You already have this examination goal.');

        $isPrimary = (bool)($data['is_primary'] ?? false)
            || !StudentExamGoal::where('user_id',$r->user()->id)->exists();
        if ($isPrimary) {
            StudentExamGoal::where('user_id',$r->user()->id)->update(['is_primary'=>false]);
        }
        $goal = StudentExamGoal::create([...$data,'user_id'=>$r->user()->id,'is_primary'=>$isPrimary]);
        LearningActivity::record($r->user(),'goal_set',$goal,['label'=>$goal->label()]);
        return back()->with('success','Examination goal added.');
    }

    public function updateGoal(Request $r, StudentExamGoal $goal)
    {
        abort_unless($goal->user_id===$r->user()->id,403);
        $data = $r->validate(['target_date'=>'nullable|date','is_primary'=>'boolean']);
        if (!empty($data['is_primary'])) {
            StudentExamGoal::where('user_id',$r->user()->id)->whereKeyNot($goal->id)
                ->update(['is_primary'=>false]);
        }
        $goal->update($data);
        return back()->with('success','Goal updated.');
    }

    public function destroyGoal(Request $r, StudentExamGoal $goal)
    {
        abort_unless($goal->user_id===$r->user()->id,403);
        $wasPrimary = $goal->is_primary;
        $goal->delete();
        if ($wasPrimary) {
            StudentExamGoal::where('user_id',$r->user()->id)->orderBy('id')->first()
                ?->update(['is_primary'=>true]);
        }
        return back()->with('success','Goal removed.');
    }

    // ---------- exam directory (student view) ----------
    public function directory(Request $r)
    {
        $goalExamIds = StudentExamGoal::where('user_id',$r->user()->id)->pluck('examination_id')->filter()->all();
        $goalCatIds = StudentExamGoal::where('user_id',$r->user()->id)->pluck('examination_category_id')->filter()->all();
        $categories = ExaminationCategory::where('is_active',true)->whereNull('parent_id')
            ->with(['children'=>fn($q)=>$q->where('is_active',true),
                    'examinations'=>fn($q)=>$q->where('is_active',true)])
            ->orderBy('sort_order')->get()
            ->map(fn($c)=>[
                'id'=>$c->id,'name_en'=>$c->name_en,'name_ne'=>$c->name_ne,
                'is_goal'=>in_array($c->id,$goalCatIds),
                'children'=>$c->children->map(fn($ch)=>['id'=>$ch->id,'name_en'=>$ch->name_en,'name_ne'=>$ch->name_ne,'is_goal'=>in_array($ch->id,$goalCatIds)])->values(),
                'examinations'=>$c->examinations->map(fn($e)=>[
                    'id'=>$e->id,'name_en'=>$e->name_en,'name_ne'=>$e->name_ne,'slug'=>$e->slug,
                    'is_goal'=>in_array($e->id,$goalExamIds),
                    'tests_count'=>ExamTest::where('examination_id',$e->id)->where('status','published')->count(),
                    'courses_count'=>Course::where('examination_id',$e->id)->where('status','published')->count(),
                ])->values(),
            ])->values();
        return Inertia::render('Student/Directory',['categories'=>$categories]);
    }

    // ---------- practice / mock tests ----------
    public function practiceTests(Request $r) { return $this->testList($r,['practice'],'Practice tests'); }
    public function mockTests(Request $r) { return $this->testList($r,['mock','examination'],'Mock tests'); }

    private function testList(Request $r, array $types, string $title)
    {
        $bookmarked = $this->bookmarkedIds($r,'exam_test');
        $tests = $this->visibleTests($r)->whereIn('test_type',$types)
            ->when($r->filled('search'),fn($q)=>$q->where(fn($x)=>$x
                ->where('title_en','like','%'.$r->search.'%')->orWhere('title_ne','like','%'.$r->search.'%')))
            ->when($r->filled('examination_id'),fn($q)=>$q->where('examination_id',$r->examination_id))
            ->with(['examination:id,name_en','category:id,name_en'])->withCount('testQuestions')
            ->latest('published_at')->paginate(15)->withQueryString();
        $tests->getCollection()->transform(fn($t)=>$this->testCard($r,$t,$bookmarked));
        return Inertia::render('Student/TestList',[
            'title'=>$title,'tests'=>$tests,
            'filters'=>$r->only(['search','examination_id']),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
        ]);
    }

    // ---------- courses ----------
    public function courses(Request $r)
    {
        $bookmarked = $this->bookmarkedIds($r,'course');
        $enrollments = Enrollment::where('user_id',$r->user()->id)
            ->whereIn('status',['active','completed'])
            ->with(['course.publishedLessons','course.examination:id,name_en','course.category:id,name_en','course.subject:id,name_en','course.teacher:id,name'])
            ->latest('enrolled_at')->get()->filter(fn($e)=>$e->course);
        $enrolledIds = $enrollments->pluck('course_id')->all();

        $catalog = Course::where('status','published')
            ->when($r->filled('search'),fn($q)=>$q->where(fn($x)=>$x
                ->where('title_en','like','%'.$r->search.'%')->orWhere('title_ne','like','%'.$r->search.'%')))
            ->when($r->filled('examination_id'),fn($q)=>$q->where('examination_id',$r->examination_id))
            ->when($r->filled('access_type'),fn($q)=>$q->where('access_type',$r->access_type))
            ->with(['publishedLessons','examination:id,name_en','category:id,name_en','subject:id,name_en','teacher:id,name'])
            ->orderBy('sort_order')->latest()->paginate(15)->withQueryString();
        $catalog->getCollection()->transform(fn($c)=>$this->courseCard($r,$c,$bookmarked,
            $enrollments->firstWhere('course_id',$c->id)));

        return Inertia::render('Student/Courses',[
            'myCourses'=>$enrollments->map(fn($e)=>$this->courseCard($r,$e->course,$bookmarked,$e))->values(),
            'catalog'=>$catalog,
            'filters'=>$r->only(['search','examination_id','access_type']),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
        ]);
    }

    public function courseShow(Request $r, Course $course)
    {
        abort_unless($course->status==='published' || $r->user()->can('update',$course),404);
        $this->progress->syncQuizLessons($r->user(),$course);
        $enrollment = Enrollment::where('user_id',$r->user()->id)->where('course_id',$course->id)
            ->whereIn('status',['active','completed'])->first();
        $course->load(['publishedLessons','examination:id,name_en','category:id,name_en','subject:id,name_en','teacher:id,name',
            'activeInstructors.user.teacherProfile',
            'publishedSections.lessons'=>fn($q)=>$q->where('status','published'),
            'materials'=>fn($q)=>$q->where('status','published')]);
        $progress = LessonProgress::where('user_id',$r->user()->id)
            ->whereIn('course_lesson_id',$course->publishedLessons->pluck('id'))->get()->keyBy('course_lesson_id');
        $lessonRow = fn($l)=>[
            'id'=>$l->id,'title_en'=>$l->title_en,'title_ne'=>$l->title_ne,
            'lesson_type'=>$l->lesson_type,'duration_minutes'=>$l->duration_minutes,
            'is_free_preview'=>(bool)$l->is_free_preview,'section_id'=>$l->course_section_id,
            'status'=>$progress[$l->id]->status ?? 'not_started',
            'accessible'=>(bool)$enrollment || $l->is_free_preview,
        ];
        $assignments = $enrollment ? \App\Models\Assignment::where('course_id',$course->id)
            ->where('status','published')->orderBy('due_at')->get()
            ->map(function($a) use ($r){
                $sub = \App\Models\AssignmentSubmission::where('assignment_id',$a->id)
                    ->where('user_id',$r->user()->id)->first();
                return [...$a->only(['id','title_en','title_ne','instructions_en','instructions_ne','max_marks','allow_file','allow_text']),
                    'due_at'=>$a->due_at?->toIso8601String(),
                    'submission'=>$sub ? ['id'=>$sub->id,'status'=>$sub->status,'marks'=>$sub->marks,
                        'feedback'=>$sub->feedback,'text'=>$sub->text,'has_file'=>(bool)$sub->file_path,
                        'submitted_at'=>$sub->submitted_at?->toIso8601String()] : null];
            })->values() : collect();
        $live = $enrollment ? \App\Models\LiveClass::where('course_id',$course->id)
            ->whereIn('status',['scheduled','live','completed'])->orderBy('starts_at')->get()
            ->map(fn($c)=>['id'=>$c->id,'title_en'=>$c->title_en,'title_ne'=>$c->title_ne,
                'description_en'=>$c->description_en,
                'starts_at'=>$c->starts_at?->toIso8601String(),'ends_at'=>$c->ends_at?->toIso8601String(),
                'status'=>$c->status,'join_open'=>$c->joinWindowOpen(),
                'has_recording'=>$c->status==='completed' && (bool)$c->recording_url,
                'host'=>$c->host?->only(['id','name'])])->values() : collect();
        $announcements = $enrollment ? $course->announcements()->with('author:id,name')->limit(10)->get()
            ->map(fn($a)=>['id'=>$a->id,'title'=>$a->title,'body'=>$a->body,
                'author'=>$a->author?->only(['id','name']),
                'published_at'=>$a->published_at?->toIso8601String()])->values() : collect();
        return Inertia::render('Student/CourseDetail',[
            'course'=>$this->courseCard($r,$course,$this->bookmarkedIds($r,'course'),$enrollment),
            'description_ne'=>$course->description_ne,
            'lessons'=>$course->publishedLessons->map($lessonRow)->values(),
            'sections'=>$course->publishedSections->map(fn($sec)=>[
                'id'=>$sec->id,'title_en'=>$sec->title_en,'title_ne'=>$sec->title_ne,
                'description_en'=>$sec->description_en,
                'lessons'=>$sec->lessons->map($lessonRow)->values(),
            ])->values(),
            'unsectionedLessons'=>$course->publishedLessons->whereNull('course_section_id')->map($lessonRow)->values(),
            'assignments'=>$assignments,
            'liveClasses'=>$live,
            'announcements'=>$announcements,
            'materials'=>$course->materials->map(fn($m)=>$this->materialCard($r,$m,$this->bookmarkedIds($r,'study_material')))->values(),
            'enrolled'=>(bool)$enrollment,
        ]);
    }

    public function enroll(Request $r, Course $course)
    {
        abort_unless($course->status==='published',404);
        if ($course->access_type==='paid'
            && !app(\App\Domain\Finance\EntitlementService::class)->subscriptionFeature($r->user(),'all_courses')) {
            abort(403,'This is a paid course ('.$course->currency.' '.$course->price.'). Add it to cart and complete payment to enroll.');
        }
        $existing = Enrollment::where('user_id',$r->user()->id)->where('course_id',$course->id)->first();
        abort_if($existing && $existing->status!=='cancelled',422,'You are already enrolled in this course.');
        if ($existing) {
            $existing->update(['status'=>'active','enrolled_at'=>now()]);
            LearningActivity::record($r->user(),'course_enrolled',$course,['source'=>'re-enroll']);
        } else {
            $this->progress->enroll($r->user(),$course);
        }
        return back()->with('success','Enrolled in '.$course->title_en.'.');
    }

    public function lessonShow(Request $r, Course $course, CourseLesson $lesson)
    {
        abort_unless($lesson->course_id===$course->id && $lesson->status==='published',404);
        $enrollment = Enrollment::where('user_id',$r->user()->id)->where('course_id',$course->id)
            ->whereIn('status',['active','completed'])->first();
        abort_unless($enrollment || $lesson->is_free_preview,403,'Enroll in this course to watch this lesson.');
        $this->progress->syncQuizLessons($r->user(),$course);
        $lessons = $course->publishedLessons()->get();
        $idx = $lessons->search(fn($l)=>$l->id===$lesson->id);
        $progress = LessonProgress::where('user_id',$r->user()->id)
            ->whereIn('course_lesson_id',$lessons->pluck('id'))->get()->keyBy('course_lesson_id');
        if ($enrollment && !isset($progress[$lesson->id])) {
            LessonProgress::create(['user_id'=>$r->user()->id,'course_lesson_id'=>$lesson->id,'status'=>'in_progress']);
            LearningActivity::record($r->user(),'lesson_started',$lesson,['course_id'=>$course->id]);
        }
        return Inertia::render('Student/Lesson',[
            'course'=>['id'=>$course->id,'title_en'=>$course->title_en],
            'lesson'=>[
                'id'=>$lesson->id,'title_en'=>$lesson->title_en,'title_ne'=>$lesson->title_ne,
                'description_en'=>$lesson->description_en,'description_ne'=>$lesson->description_ne,
                'lesson_type'=>$lesson->lesson_type,'embed_url'=>$lesson->embedUrl(),
                'video_url'=>$lesson->video_url,'body_en'=>$lesson->body_en,'body_ne'=>$lesson->body_ne,
                'duration_minutes'=>$lesson->duration_minutes,
                'content_en'=>$lesson->content_en ?? $lesson->body_en,
                'content_ne'=>$lesson->content_ne ?? $lesson->body_ne,
                'has_file'=>(bool)$lesson->file_path,
                'exam_test_id'=>$lesson->exam_test_id,
                'assignment_id'=>$lesson->assignment_id,
                'live_class_id'=>$lesson->live_class_id,
                'status'=>$progress[$lesson->id]->status ?? 'in_progress',
            ],
            'lessons'=>$lessons->map(fn($l)=>['id'=>$l->id,'title_en'=>$l->title_en,
                'status'=>$progress[$l->id]->status ?? 'not_started',
                'is_free_preview'=>(bool)$l->is_free_preview])->values(),
            'previousId'=>$idx>0 ? $lessons[$idx-1]->id : null,
            'nextId'=>$idx!==false && $idx < $lessons->count()-1 ? $lessons[$idx+1]->id : null,
            'enrolled'=>(bool)$enrollment,
            'materials'=>StudyMaterial::where('course_id',$course->id)->where('status','published')->get()
                ->map(fn($m)=>$this->materialCard($r,$m,$this->bookmarkedIds($r,'study_material')))->values(),
        ]);
    }

    public function completeLesson(Request $r, Course $course, CourseLesson $lesson)
    {
        abort_unless($lesson->course_id===$course->id,404);
        $enrollment = Enrollment::where('user_id',$r->user()->id)->where('course_id',$course->id)
            ->whereIn('status',['active','completed'])->first();
        abort_unless($enrollment,403,'Enroll in this course first.');
        $data = $r->validate(['watched_seconds'=>'nullable|integer|min:0']);
        $row = LessonProgress::firstOrNew(['user_id'=>$r->user()->id,'course_lesson_id'=>$lesson->id]);
        $already = $row->status==='completed';
        $row->fill(['status'=>'completed','completed_at'=>$row->completed_at ?? now(),
            'watched_seconds'=>max((int)$row->watched_seconds,(int)($data['watched_seconds'] ?? 0))])->save();
        if (!$already) LearningActivity::record($r->user(),'lesson_completed',$lesson,['course_id'=>$course->id]);
        $this->progress->refresh($enrollment);
        return back()->with('success','Lesson marked complete.');
    }

    public function downloadLessonFile(Request $r, Course $course, CourseLesson $lesson)
    {
        abort_unless($lesson->course_id===$course->id && $lesson->status==='published',404);
        $enrollment = Enrollment::where('user_id',$r->user()->id)->where('course_id',$course->id)
            ->whereIn('status',['active','completed'])->first();
        abort_unless($enrollment || $lesson->is_free_preview,403,'Enroll in this course first.');
        abort_unless($lesson->file_path && Storage::disk('private')->exists($lesson->file_path),404);
        LearningActivity::record($r->user(),'lesson_file_downloaded',$lesson,['course_id'=>$course->id]);
        return Storage::disk('private')->download($lesson->file_path);
    }

    // ---------- study materials ----------
    public function materials(Request $r)
    {
        $bookmarked = $this->bookmarkedIds($r,'study_material');
        $materials = StudyMaterial::publiclyVisible()
            ->when($r->filled('search'),fn($q)=>$q->where(fn($x)=>$x
                ->where('title_en','like','%'.$r->search.'%')->orWhere('title_ne','like','%'.$r->search.'%')))
            ->when($r->filled('subject_id'),fn($q)=>$q->where('subject_id',$r->subject_id))
            ->when($r->filled('examination_id'),fn($q)=>$q->where('examination_id',$r->examination_id))
            ->when($r->filled('material_type'),fn($q)=>$q->where('material_type',$r->material_type))
            ->with(['examination:id,name_en','subject:id,name_en','topic:id,name_en','course:id,title_en'])
            ->latest()->paginate(15)->withQueryString();
        $materials->getCollection()->transform(fn($m)=>$this->materialCard($r,$m,$bookmarked));
        return Inertia::render('Student/Materials',[
            'materials'=>$materials,'filters'=>$r->only(['search','subject_id','examination_id','material_type']),
            'subjects'=>Subject::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
        ]);
    }

    public function downloadMaterial(Request $r, StudyMaterial $material)
    {
        abort_unless($r->user()->can('download',$material),403,
            $material->access==='paid'
                ? 'This is paid material. Purchase a package containing it or subscribe to download.'
                : 'Enroll in the linked course to download this material.');
        $material->increment('download_count');
        LearningActivity::record($r->user(),'material_downloaded',$material);
        if ($material->file_path && Storage::disk('private')->exists($material->file_path)) {
            return Storage::disk('private')->download($material->file_path);
        }
        abort_unless($material->external_url,404,'No file is attached to this material.');
        return redirect()->away($material->external_url);
    }

    // ---------- bookmarks ----------
    public function bookmarks(Request $r)
    {
        $rows = Bookmark::where('user_id',$r->user()->id)->with('bookmarkable')->latest()->get();
        $group = fn(string $type)=>$rows->where('bookmarkable_type',$type)
            ->filter(fn($b)=>$b->bookmarkable)->values();
        return Inertia::render('Student/Bookmarks',[
            'tests'=>$group('exam_test')->map(fn($b)=>$this->testCard($r,$b->bookmarkable->loadMissing(['examination:id,name_en','category:id,name_en']),[$b->bookmarkable_id]))->values(),
            'courses'=>$group('course')->map(fn($b)=>$this->courseCard($r,$b->bookmarkable->loadMissing(['publishedLessons','examination:id,name_en','category:id,name_en','subject:id,name_en','teacher:id,name']),[$b->bookmarkable_id],
                Enrollment::where('user_id',$r->user()->id)->where('course_id',$b->bookmarkable_id)->first()))->values(),
            'materials'=>$group('study_material')->map(fn($b)=>$this->materialCard($r,$b->bookmarkable->loadMissing(['examination:id,name_en','subject:id,name_en','topic:id,name_en','course:id,title_en']),[$b->bookmarkable_id]))->values(),
            'questions'=>$group('question')->map(fn($b)=>[
                'id'=>$b->bookmarkable_id,
                'stem'=>optional($b->bookmarkable->translations->firstWhere('locale','en'))->stem
                    ?? optional($b->bookmarkable->translations->first())->stem,
                'subject'=>$b->bookmarkable->subject?->name_en,
            ])->values(),
        ]);
    }

    public function toggleBookmark(Request $r)
    {
        $data = $r->validate([
            'type'=>'required|in:exam_test,course,study_material,question',
            'id'=>'required|integer',
        ]);
        $modelClass = ['exam_test'=>ExamTest::class,'course'=>Course::class,
            'study_material'=>StudyMaterial::class,'question'=>\App\Models\Question::class][$data['type']];
        $model = $modelClass::findOrFail($data['id']);
        // Only bookmark content the student can actually see.
        if ($data['type']==='exam_test') abort_unless($this->visibleTests($r)->whereKey($model->id)->exists(),403);
        if ($data['type']==='course') abort_unless($model->status==='published',403);
        if ($data['type']==='study_material') abort_unless($model->status==='published',403);
        if ($data['type']==='question') abort_unless($model->status==='published',403);

        $existing = Bookmark::where('user_id',$r->user()->id)
            ->where('bookmarkable_type',$data['type'])->where('bookmarkable_id',$model->id)->first();
        if ($existing) {
            $existing->delete();
            return back()->with('success','Bookmark removed.');
        }
        Bookmark::create(['user_id'=>$r->user()->id,'bookmarkable_type'=>$data['type'],'bookmarkable_id'=>$model->id]);
        LearningActivity::record($r->user(),'bookmarked',$model);
        return back()->with('success','Bookmarked.');
    }

    // ---------- history / results / analytics ----------
    public function history(Request $r)
    {
        $activities = LearningActivity::where('user_id',$r->user()->id)
            ->latest('occurred_at')->latest('id')->paginate(20);
        $activities->getCollection()->transform(fn($a)=>[
            'id'=>$a->id,'type'=>$a->activity_type,'meta'=>$a->meta,
            'occurred_at'=>$a->occurred_at?->toIso8601String()]);
        return Inertia::render('Student/History',[
            'activities'=>$activities,
            'streak'=>$this->analytics->streak($r->user()),
            'last30Days'=>$this->analytics->last30Days($r->user()),
        ]);
    }

    public function results(Request $r)
    {
        $attempts = ExamAttempt::where('user_id',$r->user()->id)
            ->whereIn('status',['submitted','auto_submitted'])
            ->with('test:id,title_en,title_ne,test_type,total_marks')
            ->latest('submitted_at')->paginate(15);
        $attempts->getCollection()->transform(fn($a)=>[
            'id'=>$a->id,'test'=>$a->test?->only(['id','title_en','title_ne','test_type']),
            'status'=>$a->status,'score'=>$a->result_released_at ? $a->score : null,
            'percentage'=>$a->result_released_at ? $a->percentage : null,
            'passed'=>$a->result_released_at ? $a->passed : null,
            'total_marks'=>$a->total_marks,'released'=>(bool)$a->result_released_at,
            'submitted_at'=>$a->submitted_at?->toIso8601String(),
            'correct_count'=>$a->result_released_at ? $a->correct_count : null,
            'incorrect_count'=>$a->result_released_at ? $a->incorrect_count : null,
            'unattempted_count'=>$a->result_released_at ? $a->unattempted_count : null,
        ]);
        return Inertia::render('Student/Results',['attempts'=>$attempts]);
    }

    public function analytics(Request $r)
    {
        $user = $r->user();
        return Inertia::render('Student/Analytics',[
            'summary'=>$this->analytics->summary($user),
            'overallAccuracy'=>$this->analytics->overallAccuracy($user),
            'scoreTrend'=>$this->analytics->scoreTrend($user),
            'subjectPerformance'=>$this->analytics->subjectPerformance($user),
            'difficultyPerformance'=>$this->analytics->difficultyPerformance($user),
        ]);
    }

    public function weakTopics(Request $r)
    {
        $weak = $this->analytics->weakTopics($r->user());
        $subjectIds = collect($weak)->pluck('subject_id')->filter()->unique()->all();
        $topicIds = collect($weak)->pluck('topic_id')->all();
        $bookmarkedTests = $this->bookmarkedIds($r,'exam_test');
        $practice = $this->visibleTests($r)->where('test_type','practice')
            ->whereHas('testQuestions.question',fn($q)=>$q->whereIn('topic_id',$topicIds ?: [0])
                ->orWhereIn('subject_id',$subjectIds ?: [0]))
            ->with(['examination:id,name_en','category:id,name_en'])->withCount('testQuestions')
            ->latest('published_at')->limit(6)->get()
            ->map(fn($t)=>$this->testCard($r,$t,$bookmarkedTests))->values();
        $materials = StudyMaterial::where('status','published')
            ->where(fn($q)=>$q->whereIn('topic_id',$topicIds ?: [0])
                ->orWhereIn('subject_id',$subjectIds ?: [0]))
            ->with(['examination:id,name_en','subject:id,name_en','topic:id,name_en','course:id,title_en'])
            ->latest()->limit(6)->get()
            ->map(fn($m)=>$this->materialCard($r,$m,$this->bookmarkedIds($r,'study_material')))->values();
        return Inertia::render('Student/WeakTopics',[
            'weakTopics'=>$weak,'recommendedTests'=>$practice,'recommendedMaterials'=>$materials,
        ]);
    }

    // ---------- certificates / orders / notifications ----------
    public function certificates(Request $r)
    {
        return Inertia::render('Student/Certificates',[
            'certificates'=>Certificate::where('user_id',$r->user()->id)
                ->with(['course:id,title_en','examTest:id,title_en'])->latest('issued_at')->get()
                ->map(fn($c)=>[
                    'id'=>$c->id,'title_en'=>$c->title_en,'title_ne'=>$c->title_ne,
                    'certificate_number'=>$c->certificate_number,
                    'verification_code'=>$c->verification_code,'status'=>$c->status,
                    'issued_at'=>$c->issued_at?->toIso8601String(),
                    'course'=>$c->course?->only(['id','title_en']),
                    'test'=>$c->examTest?->only(['id','title_en']),
                    'verify_url'=>route('certificates.verify',$c->verification_code),
                ])->values(),
        ]);
    }

    public function orders(Request $r)
    {
        $orders = Order::with('items')->where('user_id',$r->user()->id)->latest()->paginate(15);
        $orders->getCollection()->transform(fn($o)=>[
            'id'=>$o->id,'order_number'=>$o->order_number,'item_type'=>$o->item_type,
            'item_title'=>$o->itemTitle(),'amount'=>(float)($o->total ?: $o->amount),'currency'=>$o->currency,
            'status'=>$o->status,'payment_method'=>$o->payment_method,
            'paid_at'=>$o->paid_at?->toIso8601String(),
            'created_at'=>$o->created_at?->toIso8601String(),
        ]);
        return Inertia::render('Student/Orders',['orders'=>$orders]);
    }

    public function notifications(Request $r)
    {
        $q = $r->user()->notifications();
        if ($r->filled('category')) $q->where('data->category', $r->category);
        $rows = $q->paginate(20)->withQueryString();
        $rows->getCollection()->transform(fn($n)=>[
            'id'=>$n->id,'type'=>class_basename($n->type),'data'=>$n->data,
            'read_at'=>$n->read_at?->toIso8601String(),
            'created_at'=>$n->created_at?->toIso8601String()]);
        return Inertia::render('Student/Notifications',[
            'notifications'=>$rows,
            'unreadCount'=>$r->user()->unreadNotifications()->count(),
            'filters'=>$r->only(['category']),
            'categories'=>\App\Domain\Communication\NotificationPreferences::CATEGORIES,
        ]);
    }

    public function markNotificationRead(Request $r, string $id)
    {
        $n = $r->user()->notifications()->whereKey($id)->firstOrFail();
        $n->markAsRead();
        return back();
    }

    public function markAllNotificationsRead(Request $r)
    {
        $r->user()->unreadNotifications->markAsRead();
        return back()->with('success','All notifications marked as read.');
    }
}
