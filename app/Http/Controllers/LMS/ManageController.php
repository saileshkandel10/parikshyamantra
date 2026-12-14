<?php
namespace App\Http\Controllers\LMS;

use App\Domain\LMS\CourseProgressService;
use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\Order;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\CertificateIssuedNotification;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Minimal course/lesson/material/certificate management (Phase 6).
 * Full LMS authoring and marketplace arrive in later phases.
 * Shared by admin and teacher portals; teachers manage only their own.
 */
class ManageController extends Controller
{
    public function __construct(private AuditLogger $audit, private CourseProgressService $progress) {}

    private function portal(Request $r): string
    {
        return str_starts_with($r->route()->getName() ?? '', 'teacher.') ? 'teacher' : 'admin';
    }

    private function ownCourses(Request $r)
    {
        $q = Course::query();
        if (!$r->user()->isCentralAdmin() && !$r->user()->hasAnyRole(['Academic Manager','Examination Manager','Academic Reviewer'])) {
            $q->where(fn($x)=>$x->where('teacher_id',$r->user()->id)
                ->orWhere('owner_user_id',$r->user()->id)
                ->orWhereHas('instructors',fn($i)=>$i->where('user_id',$r->user()->id)
                    ->whereIn('status',['active','invited'])));
        }
        return $q;
    }

    private function formOptions(): array
    {
        return [
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
            'categories'=>ExaminationCategory::where('is_active',true)->orderBy('sort_order')->get(['id','name_en']),
            'subjects'=>Subject::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
            'topics'=>Topic::where('is_active',true)->orderBy('name_en')->get(['id','name_en','subject_id']),
            'resourceCategories'=>\App\Models\ResourceCategory::where('is_active',true)->orderBy('sort_order')->get(['id','name_en']),
        ];
    }

    // ---------- courses ----------
    public function courses(Request $r)
    {
        $this->authorize('viewAny',Course::class);
        $courses = $this->ownCourses($r)
            ->when($r->filled('search'),fn($q)=>$q->where('title_en','like','%'.$r->search.'%'))
            ->when($r->filled('status'),fn($q)=>$q->where('status',$r->status))
            ->withCount(['lessons','enrollments'])->latest()->paginate(15)->withQueryString();
        return Inertia::render('LMS/Courses',[
            'portal'=>$this->portal($r),'courses'=>$courses,
            'filters'=>$r->only(['search','status']),
        ]);
    }

    public function createCourse(Request $r)
    {
        $this->authorize('create',Course::class);
        return Inertia::render('LMS/CourseForm',['portal'=>$this->portal($r),'course'=>null,...$this->formOptions()]);
    }

    private function validatedCourse(Request $r, ?Course $course=null): array
    {
        return $r->validate([
            'title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255',
            'slug'=>['nullable','string','max:255','alpha_dash',Rule::unique('courses','slug')->ignore($course?->id)],
            'description_en'=>'nullable|string','description_ne'=>'nullable|string',
            'examination_id'=>'nullable|exists:examinations,id',
            'examination_category_id'=>'nullable|exists:examination_categories,id',
            'subject_id'=>'nullable|exists:subjects,id',
            'level'=>'required|in:beginner,intermediate,advanced,all',
            'language_mode'=>'required|in:en,ne,bilingual',
            'access_type'=>'required|in:free,paid','price'=>'nullable|numeric|min:0','compare_at_price'=>'nullable|numeric|min:0',
            'status'=>'required|in:draft,submitted,under_review,approved,published,rejected,changes_requested,archived',
            'owner_type'=>'nullable|in:platform,teacher,organization',
            'certificate_enabled'=>'boolean','sort_order'=>'nullable|integer',
        ]);
    }

    public function storeCourse(Request $r)
    {
        $this->authorize('create',Course::class);
        $data = $this->validatedCourse($r);
        $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($data['title_en']).'-'.Str::lower(Str::random(6));
        $data['teacher_id'] = $r->user()->id;
        $data['owner_user_id'] = $r->user()->id;
        $data['owner_type'] = $data['owner_type'] ?? ($r->user()->isCentralAdmin() ? 'platform' : 'teacher');
        // Publication requires academic approval (Phase 7 workflow);
        // only central admins may create an already-published course.
        if (($data['status'] ?? 'draft') === 'published' && !$r->user()->isCentralAdmin()) {
            $data['status'] = 'draft';
        }
        if (($data['status'] ?? null) === 'published') $data['published_at'] = now();
        $course = Course::create($data);
        \App\Models\CourseInstructor::create([
            'course_id'=>$course->id,'user_id'=>$r->user()->id,'instructor_role'=>'owner',
            'revenue_share_percent'=>100,'can_edit'=>true,'can_manage_students'=>true,
            'can_grade'=>true,'can_view_course_earnings'=>true,'status'=>'active',
            'invited_by'=>$r->user()->id,'responded_at'=>now(),
        ]);
        $this->audit->log('courses.created',$r->user(),$course);
        return redirect()->route($this->portal($r).'.courses.show',$course)->with('success','Course created. Add lessons.');
    }

    public function showCourse(Request $r, Course $course)
    {
        $this->authorize('view',$course);
        abort_unless($this->ownCourses($r)->whereKey($course->id)->exists() || $r->user()->isCentralAdmin(),403);
        $course->load(['lessons','sections.lessons','materials','examination:id,name_en','subject:id,name_en',
            'teacher:id,name','owner:id,name',
            'instructors.user:id,name,email','reviewComments.user:id,name',
            'assignments','liveClasses.host:id,name','announcements.author:id,name']);
        $workflow = app(\App\Domain\Marketplace\CourseWorkflowService::class);
        return Inertia::render('LMS/CourseShow',[
            'portal'=>$this->portal($r),'course'=>$course,
            'enrollmentsCount'=>$course->enrollments()->count(),
            'shareTotal'=>$course->instructorShareTotal(),
            'readinessProblems'=>$workflow->readinessProblems($course),
            'canReview'=>$r->user()->can('review',$course) || $r->user()->isSuperAdmin(),
            'canPublish'=>$r->user()->can('publish',$course) || $r->user()->isSuperAdmin(),
            'canManageInstructors'=>$r->user()->can('manageInstructors',$course),
            'canEdit'=>$r->user()->can('update',$course),
            'myInstructor'=>$course->instructorFor($r->user()),
            'tests'=>\App\Models\ExamTest::where('status','published')->orderBy('title_en')->get(['id','title_en']),
            ...$this->formOptions(),
        ]);
    }

    public function editCourse(Request $r, Course $course)
    {
        $this->authorize('update',$course);
        return Inertia::render('LMS/CourseForm',['portal'=>$this->portal($r),'course'=>$course,...$this->formOptions()]);
    }

    public function updateCourse(Request $r, Course $course)
    {
        $this->authorize('update',$course);
        $data = $this->validatedCourse($r,$course);
        $data['slug'] = ($data['slug'] ?? null) ?: $course->slug;
        // Workflow transitions go through the workflow endpoint; a plain
        // edit never publishes/unpublishes. Editing a published course
        // keeps it published (documented in docs/MARKETPLACE.md).
        if (!$r->user()->isCentralAdmin()) unset($data['status'], $data['owner_type']);
        elseif (($data['status'] ?? null) === 'published' && !$course->published_at) $data['published_at'] = now();
        $course->update($data);
        $this->audit->log('courses.updated',$r->user(),$course);
        return back()->with('success','Course saved.');
    }

    public function destroyCourse(Request $r, Course $course)
    {
        $this->authorize('delete',$course);
        $course->delete();
        $this->audit->log('courses.deleted',$r->user(),$course);
        return redirect()->route($this->portal($r).'.courses.index')->with('success','Course deleted.');
    }

    public function enrollStudent(Request $r, Course $course)
    {
        $this->authorize('manageStudents',$course);
        $data = $r->validate(['email'=>'required|email']);
        $student = User::where('email',$data['email'])->first();
        abort_unless($student,422,'No user with that email exists.');
        abort_if(Enrollment::where('user_id',$student->id)->where('course_id',$course->id)->exists(),
            422,'Student is already enrolled.');
        $this->progress->enroll($student,$course,'admin');
        $this->audit->log('courses.student_enrolled',$r->user(),$course,['student_id'=>$student->id]);
        return back()->with('success','Student enrolled.');
    }

    // ---------- lessons ----------
    private function validatedLesson(Request $r): array
    {
        $data = $r->validate([
            'title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255',
            'description_en'=>'nullable|string','description_ne'=>'nullable|string',
            'lesson_type'=>'required|in:video,text,pdf,assignment,quiz,live',
            'course_section_id'=>'nullable|exists:course_sections,id',
            'video_url'=>'nullable|url|max:1024',
            'body_en'=>'nullable|string','body_ne'=>'nullable|string',
            'content_en'=>'nullable|string','content_ne'=>'nullable|string',
            'file'=>'nullable|file|max:20480|mimes:pdf',
            'assignment_id'=>'nullable|exists:assignments,id',
            'exam_test_id'=>'nullable|exists:exam_tests,id',
            'live_class_id'=>'nullable|exists:live_classes,id',
            'duration_minutes'=>'nullable|integer|min:0|max:10000',
            'sort_order'=>'nullable|integer','is_free_preview'=>'boolean',
            'status'=>'required|in:published,draft',
        ]);
        abort_if(!CourseLesson::isAllowedVideoUrl($data['video_url'] ?? null),
            422,'Only YouTube or Vimeo video URLs are allowed.');
        if ($data['lesson_type']==='quiz') abort_if(empty($data['exam_test_id']),422,'Select a published test for a quiz lesson.');
        if ($data['lesson_type']==='assignment') abort_if(empty($data['assignment_id']),422,'Select an assignment for this lesson.');
        if ($data['lesson_type']==='live') abort_if(empty($data['live_class_id']),422,'Select a live class for this lesson.');
        if ($data['lesson_type']==='pdf') abort_if(empty($data['file']) && empty($r->input('existing_file')),422,'Attach a PDF file.');
        // Keep Phase 6 body columns in sync with Phase 7 content columns.
        $data['content_en'] = $data['content_en'] ?? $data['body_en'] ?? null;
        $data['content_ne'] = $data['content_ne'] ?? $data['body_ne'] ?? null;
        $data['body_en'] = $data['body_en'] ?? $data['content_en'];
        $data['body_ne'] = $data['body_ne'] ?? $data['content_ne'];
        return $data;
    }

    public function storeLesson(Request $r, Course $course)
    {
        $this->authorize('update',$course);
        $data = $this->validatedLesson($r);
        if ($r->hasFile('file')) $data['file_path'] = $r->file('file')->store('lessons/'.$course->id,'private');
        unset($data['file']);
        $lesson = $course->lessons()->create($data);
        $this->audit->log('courses.lesson_created',$r->user(),$course,['lesson_id'=>$lesson->id]);
        return back()->with('success','Lesson added.');
    }

    public function updateLesson(Request $r, Course $course, CourseLesson $lesson)
    {
        $this->authorize('update',$course);
        abort_unless($lesson->course_id===$course->id,404);
        $r->merge(['existing_file'=>$lesson->file_path]);
        $data = $this->validatedLesson($r);
        if ($r->hasFile('file')) {
            if ($lesson->file_path) Storage::disk('private')->delete($lesson->file_path);
            $data['file_path'] = $r->file('file')->store('lessons/'.$course->id,'private');
        }
        unset($data['file']);
        $lesson->update($data);
        return back()->with('success','Lesson saved.');
    }

    public function destroyLesson(Request $r, Course $course, CourseLesson $lesson)
    {
        $this->authorize('update',$course);
        abort_unless($lesson->course_id===$course->id,404);
        $lesson->delete();
        return back()->with('success','Lesson deleted.');
    }

    // ---------- materials ----------
    private function ownMaterials(Request $r)
    {
        $q = StudyMaterial::query();
        if (!$r->user()->isCentralAdmin() && !$r->user()->hasAnyRole(['Academic Manager','Examination Manager','Content Editor'])) {
            $q->where('uploaded_by',$r->user()->id);
        }
        return $q;
    }

    public function materials(Request $r)
    {
        $this->authorize('viewAny',StudyMaterial::class);
        $materials = $this->ownMaterials($r)
            ->when($r->filled('search'),fn($q)=>$q->where('title_en','like','%'.$r->search.'%'))
            ->with(['subject:id,name_en','course:id,title_en','resourceCategory:id,name_en'])->latest()->paginate(15)->withQueryString();
        $materials->getCollection()->transform(function($m){
            $d=$m->toArray(); unset($d['file_path']); $d['has_file']=(bool)$m->file_path;
            $d['access_level']=$m->effectiveAccessLevel(); return $d;
        });
        return Inertia::render('LMS/Materials',[
            'portal'=>$this->portal($r),'materials'=>$materials,
            'courses'=>$this->ownCourses($r)->orderBy('title_en')->get(['id','title_en']),
            ...$this->formOptions(),
        ]);
    }

    private function validatedMaterial(Request $r): array
    {
        $data = $r->validate([
            'title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255',
            'description_en'=>'nullable|string','description_ne'=>'nullable|string',
            'material_type'=>'required|in:pdf,note,slides,other',
            'external_url'=>'nullable|url|max:1024',
            'file'=>'nullable|file|max:20480|mimes:pdf,doc,docx,ppt,pptx,txt,zip,jpg,jpeg,png',
            'examination_id'=>'nullable|exists:examinations,id',
            'examination_category_id'=>'nullable|exists:examination_categories,id',
            'subject_id'=>'nullable|exists:subjects,id','topic_id'=>'nullable|exists:topics,id',
            'course_id'=>'nullable|exists:courses,id',
            'access'=>'nullable|in:free,enrolled,paid',
            'access_level'=>'nullable|in:free,registered,enrolled,paid',
            'resource_category_id'=>'nullable|exists:resource_categories,id',
            'slug'=>'nullable|string|max:255','price'=>'nullable|numeric|min:0',
            'language'=>'nullable|in:en,ne,bilingual','pages'=>'nullable|integer|min:1',
            'publish_at'=>'nullable|date','expires_at'=>'nullable|date',
            'status'=>'required|in:published,draft,submitted',
        ]);
        abort_if(empty($data['file']) && empty($data['external_url']),
            422,'Attach a file or provide an external URL.');
        $data['access_level'] = $data['access_level'] ?? $data['access'] ?? 'free';
        $data['access'] = in_array($data['access_level'],['free','enrolled','paid'],true) ? $data['access_level'] : 'free';
        if ($data['access_level']==='enrolled') {
            abort_if(empty($data['course_id']),422,'Enrolled-only materials must be linked to a course.');
        }
        return $data;
    }

    public function storeMaterial(Request $r)
    {
        $this->authorize('create',StudyMaterial::class);
        $data = $this->validatedMaterial($r);
        if ($r->hasFile('file')) {
            $data['file_path'] = $r->file('file')->store('materials','private');
            $data['file_size'] = $r->file('file')->getSize();
            $data['mime_type'] = $r->file('file')->getMimeType();
        }
        unset($data['file']);
        $data['uploaded_by'] = $r->user()->id;
        // Workflow: only content publishers may publish directly; others submit.
        if ($data['status']==='published' && !$r->user()->can('content.publish')) $data['status']='submitted';
        if ($data['status']==='published') { $data['published_at']=now(); $data['publish_at'] ??= now(); }
        $data['slug'] = \Illuminate\Support\Str::slug($data['slug'] ?? '') ?: \Illuminate\Support\Str::slug($data['title_en']);
        $base=$data['slug']; $i=2;
        while (StudyMaterial::where('slug',$data['slug'])->exists()) $data['slug']=$base.'-'.$i++;
        $material = StudyMaterial::create($data);
        app(\App\Domain\Content\ContentWorkflowService::class)->record($material,'created',$r->user());
        $this->audit->log('materials.created',$r->user(),$material);
        return back()->with('success','Study material added.');
    }

    public function updateMaterial(Request $r, StudyMaterial $material)
    {
        $this->authorize('update',$material);
        $data = $this->validatedMaterial($r);
        if ($r->hasFile('file')) {
            if ($material->file_path) Storage::disk('private')->delete($material->file_path);
            $data['file_path'] = $r->file('file')->store('materials','private');
            $data['file_size'] = $r->file('file')->getSize();
            $data['mime_type'] = $r->file('file')->getMimeType();
        }
        unset($data['file']);
        if ($data['status']==='published' && !$r->user()->can('content.publish')
            && $material->status!=='published') $data['status']='submitted';
        if (empty($data['slug'])) unset($data['slug']);
        $material->update($data);
        app(\App\Domain\Content\ContentWorkflowService::class)->record($material,'edited',$r->user());
        return back()->with('success','Material saved.');
    }

    public function destroyMaterial(Request $r, StudyMaterial $material)
    {
        $this->authorize('delete',$material);
        $material->delete();
        return back()->with('success','Material deleted.');
    }

    // ---------- certificates (admin) ----------
    public function certificates(Request $r)
    {
        abort_unless($r->user()->can('certificates.view') || $r->user()->can('certificates.manage'),403);
        $certificates = Certificate::with(['user:id,name,email','course:id,title_en','examTest:id,title_en'])
            ->when($r->filled('search'),fn($q)=>$q->where('certificate_number','like','%'.$r->search.'%')
                ->orWhereHas('user',fn($u)=>$u->where('name','like','%'.$r->search.'%')))
            ->latest('issued_at')->paginate(15)->withQueryString();
        return Inertia::render('LMS/Certificates',[
            'portal'=>'admin','certificates'=>$certificates,
            'courses'=>Course::orderBy('title_en')->get(['id','title_en']),
            'tests'=>ExamTest::orderBy('title_en')->get(['id','title_en']),
        ]);
    }

    public function issueCertificate(Request $r)
    {
        $this->authorize('create',Certificate::class);
        $data = $r->validate([
            'email'=>'required|email','title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255',
            'course_id'=>'nullable|exists:courses,id','exam_test_id'=>'nullable|exists:exam_tests,id',
        ]);
        $student = User::where('email',$data['email'])->first();
        abort_unless($student,422,'No user with that email exists.');
        unset($data['email']);
        $cert = Certificate::create([...$data,'user_id'=>$student->id,'issued_by'=>$r->user()->id,
            'issued_at'=>now(),'status'=>'issued']);
        $student->notify(new CertificateIssuedNotification($cert->title_en,$cert->id));
        app(\App\Domain\Communication\NotificationDispatcher::class)->send($student,'courses',null,
            \App\Mail\BrandedMail::certificateIssued($student->name,$cert->title_en));
        $this->audit->log('certificates.issued',$r->user(),$cert);
        return back()->with('success','Certificate issued: '.$cert->certificate_number);
    }

    public function revokeCertificate(Request $r, Certificate $certificate)
    {
        $this->authorize('update',$certificate);
        $certificate->update(['status'=>'revoked']);
        $this->audit->log('certificates.revoked',$r->user(),$certificate);
        return back()->with('success','Certificate revoked.');
    }

    // ---------- orders (admin, read-only) ----------
    public function orders(Request $r)
    {
        abort_unless($r->user()->can('orders.view') || $r->user()->can('finance.view'),403);
        $orders = Order::with('user:id,name,email')
            ->when($r->filled('status'),fn($q)=>$q->where('status',$r->status))
            ->latest()->paginate(15)->withQueryString();
        $orders->getCollection()->transform(fn($o)=>[
            'id'=>$o->id,'order_number'=>$o->order_number,'user'=>$o->user?->only(['id','name','email']),
            'item_type'=>$o->item_type,'item_title'=>$o->itemTitle(),'amount'=>$o->amount,
            'currency'=>$o->currency,'status'=>$o->status,'payment_method'=>$o->payment_method,
            'paid_at'=>$o->paid_at?->toIso8601String(),'created_at'=>$o->created_at?->toIso8601String(),
        ]);
        return Inertia::render('LMS/Orders',[
            'portal'=>'admin','orders'=>$orders,
            'paidTotal'=>(float)Order::where('status','paid')->sum('amount'),
            'filters'=>$r->only(['status']),
        ]);
    }
}
