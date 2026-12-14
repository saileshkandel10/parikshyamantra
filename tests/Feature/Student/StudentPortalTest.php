<?php
namespace Tests\Feature\Student;

use App\Domain\Identity\Roles;
use App\Domain\Student\StudentAnalyticsService;
use App\Models\AttemptQuestion;
use App\Models\Bookmark;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\LearningActivity;
use App\Models\LessonProgress;
use App\Models\Order;
use App\Models\Question;
use App\Models\StudentExamGoal;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\TestVersion;
use App\Models\Topic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudentPortalTest extends TestCase
{
    use RefreshDatabase;

    private function course(array $over=[]): Course
    {
        return Course::create(array_merge([
            'slug'=>'course-'.uniqid(),'title_en'=>'Loksewa GK Course','title_ne'=>'लोकसेवा सामान्य ज्ञान',
            'level'=>'all','language_mode'=>'bilingual','access_type'=>'free','status'=>'published',
        ],$over));
    }

    private function lesson(Course $course, array $over=[]): CourseLesson
    {
        return $course->lessons()->create(array_merge([
            'title_en'=>'Lesson '.uniqid(),'title_ne'=>'पाठ','lesson_type'=>'video',
            'video_url'=>'https://www.youtube.com/watch?v=abcdefghijk','status'=>'published',
        ],$over));
    }

    private function test(array $over=[]): ExamTest
    {
        $creator = $this->makeUser(Roles::INTERNAL_TEACHER);
        $test = ExamTest::create(array_merge([
            'slug'=>'test-'.uniqid(),'title_en'=>'Mock','title_ne'=>'मक','created_by'=>$creator->id,
            'visibility'=>'platform','status'=>'published','test_type'=>'mock','duration_minutes'=>30,
            'total_marks'=>10,'passing_marks'=>4,'access_type'=>'free','published_at'=>now(),
        ],$over));
        $version = TestVersion::create(['exam_test_id'=>$test->id,'version_number'=>1,
            'snapshot'=>['items'=>[]],'content_hash'=>hash('sha256',(string)$test->id),'created_by'=>$creator->id]);
        $test->forceFill(['published_version_id'=>$version->id,'current_version'=>1])->save();
        return $test->fresh();
    }

    private function attempt(User $student, ExamTest $test, array $over=[]): ExamAttempt
    {
        return ExamAttempt::create(array_merge([
            'exam_test_id'=>$test->id,'test_version_id'=>$test->published_version_id,'user_id'=>$student->id,
            'attempt_number'=>1,'status'=>'submitted','started_at'=>now()->subHour(),
            'expires_at'=>now()->subMinutes(30),'submitted_at'=>now()->subMinutes(30),
            'total_marks'=>10,'score'=>8,'percentage'=>80,'passed'=>true,
            'correct_count'=>4,'incorrect_count'=>1,'unattempted_count'=>0,
            'result_released_at'=>now()->subMinutes(30),
        ],$over));
    }

    public function test_goals_multiple_primary_dedupe_and_isolation(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $other = $this->makeUser(Roles::STUDENT);
        $cat = ExaminationCategory::create(['name_en'=>'Government','name_ne'=>'सरकारी','slug'=>'gov','is_active'=>true]);
        $exam = Examination::create(['examination_category_id'=>$cat->id,'name_en'=>'Loksewa','name_ne'=>'लोकसेवा','slug'=>'loksewa','is_active'=>true]);
        $exam2 = Examination::create(['examination_category_id'=>$cat->id,'name_en'=>'Banking','name_ne'=>'बैंकिङ','slug'=>'banking','is_active'=>true]);

        $this->actingAs($student)->post(route('student.goals.store'),['examination_id'=>$exam->id])
            ->assertSessionHasNoErrors();
        $this->actingAs($student)->post(route('student.goals.store'),['examination_id'=>$exam2->id,'is_primary'=>true])
            ->assertSessionHasNoErrors();
        $this->assertSame(2,StudentExamGoal::where('user_id',$student->id)->count());
        $this->assertSame($exam2->id,StudentExamGoal::where('user_id',$student->id)->where('is_primary',true)->value('examination_id'));
        // Duplicate blocked.
        $this->actingAs($student)->post(route('student.goals.store'),['examination_id'=>$exam->id])
            ->assertUnprocessable();
        // Empty goal blocked.
        $this->actingAs($student)->post(route('student.goals.store'),[])->assertUnprocessable();
        // Other student cannot touch the goal.
        $goal = StudentExamGoal::where('user_id',$student->id)->first();
        $this->actingAs($other)->delete(route('student.goals.destroy',$goal->id))->assertForbidden();
        $this->actingAs($other)->patch(route('student.goals.update',$goal->id),['is_primary'=>true])->assertForbidden();
        // Goal activity recorded.
        $this->assertDatabaseHas('learning_activities',['user_id'=>$student->id,'activity_type'=>'goal_set']);
    }

    public function test_dashboard_stats_are_real(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->course();
        $l1 = $this->lesson($course); $l2 = $this->lesson($course);
        Enrollment::create(['user_id'=>$student->id,'course_id'=>$course->id,'status'=>'active',
            'enrolled_at'=>now(),'progress_percent'=>50]);
        LessonProgress::create(['user_id'=>$student->id,'course_lesson_id'=>$l1->id,'status'=>'completed','completed_at'=>now()]);
        $test = $this->test();
        $this->attempt($student,$test,['percentage'=>80]);
        $this->attempt($student,$test,['attempt_number'=>2,'percentage'=>60,'score'=>6]);
        LearningActivity::record($student,'lesson_completed',$l1);

        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->component('Student/Dashboard')
                ->where('summary.enrolled_courses',1)
                ->where('summary.tests_attempted',2)
                ->where('summary.average_score',70)
                ->where('summary.learning_progress',50)
                ->where('summary.completed_lessons',1)
                ->where('summary.total_lessons',2)
                ->where('summary.study_streak',1));
    }

    public function test_streak_consecutive_days_nepal_timezone(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $tz = 'Asia/Kathmandu';
        foreach ([0,1,2,4] as $daysAgo) {
            LearningActivity::create(['user_id'=>$student->id,'activity_type'=>'lesson_completed',
                'occurred_at'=>CarbonImmutable::now($tz)->subDays($daysAgo)->setTime(10,0)->utc()]);
        }
        // Today + yesterday + day before = 3 (gap at 3 days ago).
        $this->assertSame(3,app(StudentAnalyticsService::class)->streak($student));
        $this->assertCount(30,app(StudentAnalyticsService::class)->last30Days($student));
    }

    public function test_recommendations_goal_match_and_exclusions(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $cat = ExaminationCategory::create(['name_en'=>'Government','name_ne'=>'सरकारी','slug'=>'gov','is_active'=>true]);
        $exam = Examination::create(['examination_category_id'=>$cat->id,'name_en'=>'Loksewa','name_ne'=>'लोकसेवा','slug'=>'loksewa','is_active'=>true]);
        StudentExamGoal::create(['user_id'=>$student->id,'examination_id'=>$exam->id,'is_primary'=>true]);

        $matchCourse = $this->course(['examination_id'=>$exam->id,'title_en'=>'Matched Course']);
        $enrolledCourse = $this->course(['examination_id'=>$exam->id,'title_en'=>'Enrolled Course']);
        $this->course(['title_en'=>'Unrelated Course']);
        Enrollment::create(['user_id'=>$student->id,'course_id'=>$enrolledCourse->id,'status'=>'active','enrolled_at'=>now()]);
        $matchTest = $this->test(['examination_id'=>$exam->id,'title_en'=>'Matched Test']);
        $attemptedTest = $this->test(['examination_id'=>$exam->id,'title_en'=>'Attempted Test']);
        $this->attempt($student,$attemptedTest);
        StudyMaterial::create(['title_en'=>'Matched Material','title_ne'=>'सामग्री','examination_id'=>$exam->id,
            'external_url'=>'https://example.com/a.pdf','access'=>'free','status'=>'published']);

        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p
                ->where('recommended.courses.0.id',$matchCourse->id)
                ->where('recommended.courses.0.reason','Matches your Loksewa goal')
                ->has('recommended.courses',1)
                ->where('recommended.tests.0.id',$matchTest->id)
                ->has('recommended.tests',1)
                ->has('recommended.materials',1));
    }

    public function test_practice_and_mock_filtering_by_test_type(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $this->test(['test_type'=>'practice','title_en'=>'Practice One']);
        $this->test(['test_type'=>'mock','title_en'=>'Mock One']);
        $this->test(['test_type'=>'examination','title_en'=>'Exam One']);

        $this->actingAs($student)->get(route('student.practice-tests'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->component('Student/TestList')->has('tests.data',1)
                ->where('tests.data.0.title_en','Practice One'));
        $this->actingAs($student)->get(route('student.mock-tests'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->has('tests.data',2));
    }

    public function test_course_enroll_free_paid_locked_duplicate_and_lesson_completion_certificate(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $free = $this->course(['certificate_enabled'=>true]);
        $l1 = $this->lesson($free); $l2 = $this->lesson($free,['lesson_type'=>'text','video_url'=>null,'body_en'=>'Read this']);
        $paid = $this->course(['access_type'=>'paid','price'=>1500,'title_en'=>'Paid Course']);

        $this->actingAs($student)->post(route('student.courses.enroll',$paid->id))->assertForbidden();
        $this->actingAs($student)->post(route('student.courses.enroll',$free->id))->assertSessionHasNoErrors();
        $this->actingAs($student)->post(route('student.courses.enroll',$free->id))->assertUnprocessable();
        $this->assertDatabaseHas('learning_activities',['user_id'=>$student->id,'activity_type'=>'course_enrolled']);

        // Lesson page embeds allowlisted video.
        $this->actingAs($student)->get(route('student.lessons.show',[$free->id,$l1->id]))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->component('Student/Lesson')
                ->where('lesson.embed_url','https://www.youtube-nocookie.com/embed/abcdefghijk'));

        $this->actingAs($student)->post(route('student.lessons.complete',[$free->id,$l1->id]))->assertSessionHasNoErrors();
        $enrollment = Enrollment::where('user_id',$student->id)->where('course_id',$free->id)->first();
        $this->assertSame(50.0,(float)$enrollment->progress_percent);
        $this->actingAs($student)->post(route('student.lessons.complete',[$free->id,$l2->id]))->assertSessionHasNoErrors();
        $enrollment->refresh();
        $this->assertSame('completed',$enrollment->status);
        $this->assertSame(100.0,(float)$enrollment->progress_percent);
        // Auto-certificate + notification.
        $cert = Certificate::where('user_id',$student->id)->where('course_id',$free->id)->first();
        $this->assertNotNull($cert);
        $this->assertSame(1,$student->notifications()->count());
    }

    public function test_lesson_access_locked_without_enrollment_except_preview(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->course();
        $locked = $this->lesson($course);
        $preview = $this->lesson($course,['is_free_preview'=>true]);
        $this->actingAs($student)->get(route('student.lessons.show',[$course->id,$locked->id]))->assertForbidden();
        $this->actingAs($student)->get(route('student.lessons.show',[$course->id,$preview->id]))->assertOk();
        $this->actingAs($student)->post(route('student.lessons.complete',[$course->id,$preview->id]))->assertForbidden();
    }

    public function test_material_download_gating_and_count(): void
    {
        Storage::fake('private');
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->course();
        $free = StudyMaterial::create(['title_en'=>'Free','title_ne'=>'निःशुल्क','external_url'=>'https://example.com/f.pdf','access'=>'free','status'=>'published']);
        $enrolledOnly = StudyMaterial::create(['title_en'=>'Enrolled','title_ne'=>'भर्ना','course_id'=>$course->id,
            'file_path'=>'materials/secret.pdf','access'=>'enrolled','status'=>'published']);
        Storage::disk('private')->put('materials/secret.pdf','PDF');
        $paid = StudyMaterial::create(['title_en'=>'Paid','title_ne'=>'शुल्क','external_url'=>'https://example.com/p.pdf','access'=>'paid','status'=>'published']);

        $this->actingAs($student)->get(route('student.materials.download',$free->id))->assertRedirect('https://example.com/f.pdf');
        $this->assertSame(1,$free->fresh()->download_count);
        $this->actingAs($student)->get(route('student.materials.download',$enrolledOnly->id))->assertForbidden();
        $this->actingAs($student)->get(route('student.materials.download',$paid->id))->assertForbidden();

        Enrollment::create(['user_id'=>$student->id,'course_id'=>$course->id,'status'=>'active','enrolled_at'=>now()]);
        $this->actingAs($student)->get(route('student.materials.download',$enrolledOnly->id))->assertOk();
        $this->assertSame(1,$enrolledOnly->fresh()->download_count);
        $this->assertDatabaseHas('learning_activities',['user_id'=>$student->id,'activity_type'=>'material_downloaded']);
    }

    public function test_bookmarks_toggle_and_isolation(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $other = $this->makeUser(Roles::STUDENT);
        $course = $this->course();
        $draft = $this->course(['status'=>'draft','title_en'=>'Draft Course']);

        $this->actingAs($student)->post(route('student.bookmarks.toggle'),['type'=>'course','id'=>$course->id])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bookmarks',['user_id'=>$student->id,'bookmarkable_type'=>'course','bookmarkable_id'=>$course->id]);
        $this->actingAs($student)->get(route('student.bookmarks.index'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->has('courses',1));
        $this->actingAs($other)->get(route('student.bookmarks.index'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->has('courses',0));
        // Cannot bookmark invisible draft.
        $this->actingAs($student)->post(route('student.bookmarks.toggle'),['type'=>'course','id'=>$draft->id])
            ->assertForbidden();
        // Toggle off.
        $this->actingAs($student)->post(route('student.bookmarks.toggle'),['type'=>'course','id'=>$course->id]);
        $this->assertSame(0,Bookmark::count());
    }

    public function test_analytics_and_weak_topics_accuracy(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $subject = Subject::factory()->create(['slug'=>'gk2']);
        $weak = Topic::factory()->create(['subject_id'=>$subject->id,'name_en'=>'Weak Topic','slug'=>'weak']);
        $strong = Topic::factory()->create(['subject_id'=>$subject->id,'name_en'=>'Strong Topic','slug'=>'strong']);
        $test = $this->test();
        $attempt = $this->attempt($student,$test,['percentage'=>50]);
        $question = Question::create(['type'=>'single_choice','difficulty'=>'easy','marks'=>1,'negative_marks'=>0,
            'subject_id'=>$subject->id,'topic_id'=>$weak->id,'created_by'=>$student->id,'status'=>'published',
            'visibility'=>'platform','language_mode'=>'en']);
        $version = $question->versions()->create(['version_number'=>1,'snapshot'=>[],'content_hash'=>hash('sha256','x')]);
        // Weak: 1/4 correct. Strong: 3/3 correct. Need distinct questions (unique attempt+question).
        $mk = function(Topic $topic,bool $correct,int $i) use ($attempt,$subject,$student) {
            $q = Question::create(['type'=>'single_choice','difficulty'=>'medium','marks'=>1,'negative_marks'=>0,
                'subject_id'=>$subject->id,'topic_id'=>$topic->id,'created_by'=>$student->id,'status'=>'published',
                'visibility'=>'platform','language_mode'=>'en']);
            $v = $q->versions()->create(['version_number'=>1,'snapshot'=>['difficulty'=>'medium'],'content_hash'=>hash('sha256','q'.$q->id)]);
            AttemptQuestion::create(['exam_attempt_id'=>$attempt->id,'question_id'=>$q->id,'question_version_id'=>$v->id,
                'subject_id'=>$subject->id,'topic_id'=>$topic->id,'sort_order'=>$i,
                'snapshot'=>['difficulty'=>'medium','mapping'=>['topic_id'=>$topic->id]],'answer_key'=>[],
                'marks'=>1,'negative_marks'=>0,'answer'=>['selected'=>[1]],'is_correct'=>$correct,
                'marks_awarded'=>$correct?1:0]);
        };
        $mk($weak,true,0); $mk($weak,false,1); $mk($weak,false,2); $mk($weak,false,3);
        $mk($strong,true,4); $mk($strong,true,5); $mk($strong,true,6);

        $svc = app(StudentAnalyticsService::class);
        $weakRows = $svc->weakTopics($student);
        $this->assertSame('Weak Topic',$weakRows[0]['label']);
        $this->assertSame(25.0,$weakRows[0]['accuracy']);
        $this->assertSame(57.1,$svc->overallAccuracy($student));
        $subjects = $svc->subjectPerformance($student);
        $this->assertSame(7,$subjects[0]['attempted']);

        $this->actingAs($student)->get(route('student.weak-topics'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->component('Student/WeakTopics')
                ->where('weakTopics.0.label','Weak Topic'));
        $this->actingAs($student)->get(route('student.analytics'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->component('Student/Analytics')->has('scoreTrend',1));
    }

    public function test_results_isolation_certificates_verify_and_orders(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $other = $this->makeUser(Roles::STUDENT);
        $test = $this->test();
        $this->attempt($student,$test);
        $this->actingAs($student)->get(route('student.results'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->has('attempts.data',1));
        $this->actingAs($other)->get(route('student.results'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->has('attempts.data',0));

        $cert = Certificate::create(['user_id'=>$student->id,'title_en'=>'Completion','title_ne'=>'सम्पन्नता','status'=>'issued']);
        $this->get(route('certificates.verify',$cert->verification_code))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->component('Public/CertificateVerify')
                ->where('certificate.valid',true)->where('certificate.holder',$student->name));
        $cert->update(['status'=>'revoked']);
        $this->get(route('certificates.verify',$cert->verification_code))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->where('certificate.valid',false));
        $this->get(route('certificates.verify','nonexistent-code'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->where('certificate',null));

        $course = $this->course();
        Order::create(['user_id'=>$student->id,'item_type'=>'course','item_id'=>$course->id,
            'amount'=>1000,'status'=>'paid','paid_at'=>now()]);
        Order::create(['user_id'=>$other->id,'item_type'=>'course','item_id'=>$course->id,
            'amount'=>500,'status'=>'paid','paid_at'=>now()]);
        $this->actingAs($student)->get(route('student.orders'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->has('orders.data',1)
                ->where('orders.data.0.item_title',$course->title_en));
        // Admin revenue sums paid orders only.
        $accountant = $this->makeUser(Roles::ACCOUNTANT);
        $this->actingAs($accountant)->get(route('admin.orders.index'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->where('paidTotal',1500));
        $this->actingAs($accountant)->get(route('admin.dashboard'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->where('stats.revenue',1500));
    }

    public function test_notifications_mark_read_and_unread_count(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $student->notify(new \App\Notifications\CertificateIssuedNotification('GK Course',1));
        $student->notify(new \App\Notifications\ResultReleasedNotification('Mock',1));
        $this->assertSame(2,$student->unreadNotifications()->count());

        $this->actingAs($student)->get(route('student.notifications'))->assertOk()
            ->assertInertia(fn(Assert $p)=>$p->where('unreadCount',2)->has('notifications.data',2)
                ->where('auth.user.unread_notifications',2));
        $first = $student->notifications()->first();
        $this->actingAs($student)->post(route('student.notifications.read',$first->id));
        $this->assertSame(1,$student->fresh()->unreadNotifications()->count());
        $this->actingAs($student)->post(route('student.notifications.read-all'));
        $this->assertSame(0,$student->fresh()->unreadNotifications()->count());
        // Cannot mark another user's notification.
        $other = $this->makeUser(Roles::STUDENT);
        $other->notify(new \App\Notifications\ResultReleasedNotification('Mock',1));
        $theirs = $other->notifications()->first();
        $this->actingAs($student)->post(route('student.notifications.read',$theirs->id))->assertNotFound();
    }

    public function test_teacher_manages_own_courses_and_materials_admin_certificates(): void
    {
        Storage::fake('private');
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $otherTeacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $this->actingAs($teacher)->post(route('teacher.courses.store'),[
            'title_en'=>'Teacher Course','title_ne'=>'शिक्षक पाठ्यक्रम','level'=>'all',
            'language_mode'=>'bilingual','access_type'=>'free','status'=>'published',
        ])->assertSessionHasNoErrors();
        $course = Course::firstOrFail();
        $this->assertSame($teacher->id,$course->teacher_id);
        // Phase 7: teachers cannot publish directly — workflow review required.
        $this->assertSame('draft',$course->status);
        $this->assertSame('teacher',$course->owner_type);
        // Other teacher cannot edit it.
        $this->actingAs($otherTeacher)->put(route('teacher.courses.update',$course->id),[
            'title_en'=>'Hijack','title_ne'=>'x','level'=>'all','language_mode'=>'en',
            'access_type'=>'free','status'=>'published',
        ])->assertForbidden();
        // Lesson with disallowed video host blocked.
        $this->actingAs($teacher)->post(route('teacher.courses.lessons.store',$course->id),[
            'title_en'=>'L1','title_ne'=>'पाठ','lesson_type'=>'video',
            'video_url'=>'https://evil.example.com/embed/1','status'=>'published',
        ])->assertUnprocessable();
        $this->actingAs($teacher)->post(route('teacher.courses.lessons.store',$course->id),[
            'title_en'=>'L1','title_ne'=>'पाठ','lesson_type'=>'video',
            'video_url'=>'https://vimeo.com/123456789','status'=>'published','is_free_preview'=>true,
        ])->assertSessionHasNoErrors();
        // Material upload private.
        $this->actingAs($teacher)->post(route('teacher.materials.store'),[
            'title_en'=>'Notes','title_ne'=>'नोट','material_type'=>'pdf','access'=>'free','status'=>'published',
            'file'=>UploadedFile::fake()->create('notes.pdf',100,'application/pdf'),
        ])->assertSessionHasNoErrors();
        $material = StudyMaterial::firstOrFail();
        Storage::disk('private')->assertExists($material->file_path);
        // Admin enroll + certificate issue/revoke.
        $student = $this->makeUser(Roles::STUDENT);
        $admin = $this->makeUser(Roles::ADMIN);
        $this->actingAs($admin)->post(route('admin.courses.enroll-student',$course->id),['email'=>$student->email])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('enrollments',['user_id'=>$student->id,'course_id'=>$course->id]);
        $this->actingAs($admin)->post(route('admin.certificates.store'),[
            'email'=>$student->email,'title_en'=>'Manual Cert','title_ne'=>'प्रमाणपत्र','course_id'=>$course->id,
        ])->assertSessionHasNoErrors();
        $cert = Certificate::firstOrFail();
        $this->actingAs($admin)->post(route('admin.certificates.revoke',$cert->id))->assertSessionHasNoErrors();
        $this->assertSame('revoked',$cert->fresh()->status);
        // Student cannot reach management.
        $this->actingAs($student)->get(route('admin.courses.index'))->assertForbidden();
        $this->actingAs($student)->get(route('teacher.courses.index'))->assertForbidden();
    }

    public function test_guest_and_wrong_role_blocked_from_student_portal(): void
    {
        $this->get(route('student.dashboard'))->assertRedirect(route('login'));
        $this->get(route('student.courses.index'))->assertRedirect(route('login'));
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $this->actingAs($teacher)->get(route('student.dashboard'))->assertForbidden();
        $this->actingAs($teacher)->get(route('student.analytics'))->assertForbidden();
    }
}
