<?php
namespace Tests\Feature\Marketplace;

use App\Domain\Identity\Roles;
use App\Domain\Marketplace\CommissionService;
use App\Domain\Marketplace\EarningsService;
use App\Models\Assignment;
use App\Models\CommissionRule;
use App\Models\Course;
use App\Models\CourseInstructor;
use App\Models\CourseLesson;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\FinancialTransaction;
use App\Models\LiveClass;
use App\Models\Order;
use App\Models\PayoutRequest;
use App\Models\Subject;
use App\Models\TeacherApplication;
use App\Models\TeacherProfile;
use App\Models\TestVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        CommissionRule::create(['scope' => 'platform', 'platform_share_percent' => 30, 'is_active' => true]);
    }

    private function teacher(string $role = Roles::EXTERNAL_TEACHER, string $type = 'external'): User
    {
        $user = $this->makeUser($role);
        TeacherProfile::create(['user_id' => $user->id, 'teacher_type' => $type, 'type' => $type,
            'verification_status' => 'verified', 'is_verified' => true, 'is_public' => true,
            'verified_at' => now(), 'headline_en' => 'Expert teacher', 'bio_en' => 'Bio text']);
        return $user->fresh();
    }

    private function course(User $owner, array $over = [], float $ownerShare = 100): Course
    {
        $course = Course::create(array_merge([
            'title_en' => 'Loksewa Course', 'title_ne' => 'लोकसेवा पाठ्यक्रम',
            'slug' => 'course-'.Str::random(8), 'description_en' => 'Full preparation.',
            'level' => 'all', 'language_mode' => 'bilingual', 'access_type' => 'paid',
            'price' => 1000, 'currency' => 'NPR', 'status' => 'draft',
            'owner_type' => 'teacher', 'owner_user_id' => $owner->id, 'teacher_id' => $owner->id,
        ], $over));
        CourseInstructor::create(['course_id' => $course->id, 'user_id' => $owner->id,
            'instructor_role' => 'owner', 'revenue_share_percent' => $ownerShare,
            'can_edit' => true, 'can_manage_students' => true, 'can_grade' => true,
            'can_view_course_earnings' => true, 'status' => 'active']);
        return $course->fresh();
    }

    private function addLesson(Course $course, array $over = []): CourseLesson
    {
        return CourseLesson::create(array_merge([
            'course_id' => $course->id, 'title_en' => 'Lesson', 'title_ne' => 'पाठ',
            'lesson_type' => 'text', 'content_en' => 'Content', 'status' => 'published',
            'sort_order' => 1,
        ], $over));
    }

    private function publishedCourse(User $owner, array $over = [], float $share = 100): Course
    {
        $course = $this->course($owner, array_merge(['status' => 'published',
            'published_at' => now(), 'approved_at' => now()], $over), $share);
        $section = $course->sections()->create(['title_en' => 'Section 1', 'is_published' => true, 'sort_order' => 1]);
        $this->addLesson($course, ['course_section_id' => $section->id]);
        return $course->fresh();
    }

    private function enroll(User $student, Course $course): Enrollment
    {
        return Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id,
            'status' => 'active', 'enrolled_at' => now(), 'source' => 'manual']);
    }

    private function addInstructor(Course $course, User $user, string $role, float $share, array $flags = []): CourseInstructor
    {
        return CourseInstructor::create(array_merge([
            'course_id' => $course->id, 'user_id' => $user->id, 'instructor_role' => $role,
            'revenue_share_percent' => $share, 'status' => 'active',
            'can_edit' => $role === 'co_instructor', 'can_manage_students' => true,
            'can_grade' => true, 'can_view_course_earnings' => false,
        ], $flags));
    }

    // ---------- teacher types / application / profile ----------

    public function test_guest_teacher_application_approval_assigns_role_and_profile(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        $applicant = $this->makeUser(Roles::STUDENT);
        $application = TeacherApplication::create(['user_id' => $applicant->id,
            'preferred_type' => 'guest', 'qualification' => 'MEd', 'experience_years' => 5,
            'subjects' => 'Math', 'bio' => 'Guest bio', 'status' => 'pending']);

        $this->actingAs($admin)->post(route('admin.teacher-applications.review', $application->id),
            ['decision' => 'approved', 'teacher_type' => 'guest'])->assertSessionHasNoErrors();

        $applicant->refresh();
        $this->assertTrue($applicant->hasRole(Roles::GUEST_TEACHER));
        $profile = $applicant->teacherProfile;
        $this->assertSame('guest', $profile->teacher_type);
        $this->assertSame('verified', $profile->verification_status);
        $this->assertNotEmpty($profile->slug);
        $this->actingAs($applicant->fresh())->get('/teacher')->assertOk();
        $this->actingAs($applicant->fresh())->get('/admin')->assertForbidden();
    }

    public function test_academic_reviewer_appointed_by_admin_only_and_role_sync(): void
    {
        // Applicants cannot choose academic_reviewer.
        $student = $this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('applications.teacher.store'), [
            'preferred_type' => 'academic_reviewer', 'qualification' => 'PhD',
            'experience_years' => 10, 'subjects' => 'All',
        ])->assertSessionHasErrors('preferred_type');

        $admin = $this->makeUser(Roles::ADMIN);
        $teacher = $this->teacher();
        $this->actingAs($admin)->patch(route('admin.teachers.update', $teacher->teacherProfile->id),
            ['teacher_type' => 'academic_reviewer', 'verification_status' => 'verified', 'is_public' => true])
            ->assertSessionHasNoErrors();
        $teacher->refresh();
        $this->assertTrue($teacher->hasRole(Roles::ACADEMIC_REVIEWER));
        $this->assertFalse($teacher->hasRole(Roles::EXTERNAL_TEACHER));
        $this->assertTrue($teacher->can('courses.review'));
        $this->assertFalse($teacher->can('earnings.view'));
        $this->actingAs($teacher)->get('/admin')->assertOk();
    }

    public function test_profile_specializations_and_public_profile_privacy(): void
    {
        $teacher = $this->teacher();
        $subject = Subject::factory()->create(['name_en' => 'Mathematics']);
        $this->actingAs($teacher)->patch(route('teacher.profile.update'), [
            'headline_en' => 'Math expert', 'bio_en' => 'Public bio', 'is_public' => true,
            'subject_ids' => [$subject->id],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('teacher_specializations',
            ['teacher_profile_id' => $teacher->teacherProfile->id, 'subject_id' => $subject->id]);

        $course = $this->publishedCourse($teacher);
        $slug = $teacher->teacherProfile->fresh()->slug;
        $this->get(route('public.teachers.show', $slug))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/TeacherProfile')
                ->where('teacher.name', $teacher->name)
                ->missing('teacher.email')->missing('teacher.phone')
                ->has('courses', 1));

        // Private or unverified profiles are hidden.
        $teacher->teacherProfile->update(['is_public' => false]);
        $this->get(route('public.teachers.show', $slug))->assertNotFound();
        $teacher->teacherProfile->update(['is_public' => true, 'verification_status' => 'suspended']);
        $this->get(route('public.teachers.show', $slug))->assertNotFound();
    }

    // ---------- ownership / co-instructors / workflow ----------

    public function test_co_instructor_invite_accept_and_permission_flags(): void
    {
        $owner = $this->teacher();
        $co = $this->teacher();
        $assistant = $this->teacher(Roles::ASSISTANT_TEACHER, 'assistant');
        $other = $this->teacher();
        $course = $this->course($owner, [], 60);
        $this->addLesson($course);

        $this->actingAs($owner)->post(route('teacher.courses.instructors.store', $course->id), [
            'email' => $co->email, 'instructor_role' => 'co_instructor', 'revenue_share_percent' => 40,
        ])->assertSessionHasNoErrors();
        $invite = CourseInstructor::where('course_id', $course->id)->where('user_id', $co->id)->firstOrFail();
        $this->assertSame('invited', $invite->status);
        $this->assertSame(1, $co->fresh()->unreadNotifications()->count());
        // Invited (not yet active) cannot edit.
        $this->actingAs($co)->get(route('teacher.courses.show', $course->id))->assertForbidden();

        $this->actingAs($co)->post(route('teacher.invitations.respond', $invite->id),
            ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->actingAs($co)->get(route('teacher.courses.show', $course->id))->assertOk();

        // Assistant defaults: grade/manage students, no edit.
        $this->actingAs($owner)->post(route('teacher.courses.instructors.store', $course->id), [
            'email' => $assistant->email, 'instructor_role' => 'assistant', 'revenue_share_percent' => 0,
        ])->assertSessionHasNoErrors();
        $aInvite = CourseInstructor::where('user_id', $assistant->id)->firstOrFail();
        $this->assertFalse((bool) $aInvite->can_edit);
        $this->assertTrue((bool) $aInvite->can_grade);
        $this->actingAs($assistant)->post(route('teacher.invitations.respond', $aInvite->id),
            ['decision' => 'accept']);
        $this->actingAs($assistant)->put(route('teacher.courses.update', $course->id), [
            'title_en' => 'Hijack', 'title_ne' => 'x', 'level' => 'all',
            'language_mode' => 'en', 'access_type' => 'paid', 'price' => 1000, 'status' => 'draft',
        ])->assertForbidden();
        // Assistant cannot publish either.
        $this->actingAs($assistant)->post(route('teacher.courses.workflow', $course->id),
            ['action' => 'publish'])->assertForbidden();
        // Unrelated teacher blocked everywhere.
        $this->actingAs($other)->get(route('teacher.courses.show', $course->id))->assertForbidden();
        $this->actingAs($other)->post(route('teacher.courses.workflow', $course->id),
            ['action' => 'submit'])->assertForbidden();
    }

    public function test_course_workflow_self_approve_blocked_and_readiness(): void
    {
        $owner = $this->teacher();
        $reviewer = $this->makeUser(Roles::ACADEMIC_MANAGER);
        $course = $this->course($owner, [], 90); // shares do not sum to 100
        $section = $course->sections()->create(['title_en' => 'S1', 'is_published' => true]);
        $this->addLesson($course, ['course_section_id' => $section->id]);

        // Shares at 90% block submission (readiness).
        $this->actingAs($owner)->post(route('teacher.courses.workflow', $course->id),
            ['action' => 'submit'])->assertUnprocessable();
        $course->instructors()->where('user_id', $owner->id)->update(['revenue_share_percent' => 100]);
        $this->actingAs($owner)->post(route('teacher.courses.workflow', $course->id),
            ['action' => 'submit'])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $course->fresh()->status);

        // Owner cannot approve own course; reviewer can, but publish blocked by shares.
        $this->actingAs($owner)->post(route('teacher.courses.workflow', $course->id),
            ['action' => 'approve'])->assertForbidden();
        $this->actingAs($reviewer)->post(route('admin.courses.workflow', $course->id),
            ['action' => 'approve'])->assertSessionHasNoErrors();
        // Shares broken after approval block publishing.
        $course->instructors()->where('user_id', $owner->id)->update(['revenue_share_percent' => 90]);
        $this->actingAs($reviewer)->post(route('admin.courses.workflow', $course->id),
            ['action' => 'publish'])->assertUnprocessable();
        $course->instructors()->where('user_id', $owner->id)->update(['revenue_share_percent' => 100]);

        // Request changes needs comment, resubmit, publish.
        $this->actingAs($reviewer)->post(route('admin.courses.workflow', $course->id),
            ['action' => 'request_changes'])->assertUnprocessable();
        $this->actingAs($reviewer)->post(route('admin.courses.workflow', $course->id),
            ['action' => 'request_changes', 'comment' => 'Fix the intro.'])->assertSessionHasNoErrors();
        $this->assertSame('changes_requested', $course->fresh()->status);
        $this->actingAs($owner)->post(route('teacher.courses.workflow', $course->id),
            ['action' => 'submit'])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->post(route('admin.courses.workflow', $course->id),
            ['action' => 'start_review'])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->post(route('admin.courses.workflow', $course->id),
            ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->post(route('admin.courses.workflow', $course->id),
            ['action' => 'publish'])->assertSessionHasNoErrors();
        $this->assertSame('published', $course->fresh()->status);
        $this->assertNotNull($course->fresh()->published_at);
        $this->assertDatabaseHas('course_review_comments', ['course_id' => $course->id, 'action' => 'changes_requested']);

        // Editing published keeps published.
        $this->actingAs($owner)->put(route('teacher.courses.update', $course->id), [
            'title_en' => 'Renamed', 'title_ne' => 'x', 'level' => 'all', 'language_mode' => 'en',
            'access_type' => 'paid', 'price' => 1000, 'status' => 'draft',
        ])->assertSessionHasNoErrors();
        $this->assertSame('published', $course->fresh()->status);
    }

    // ---------- curriculum / assignments / quiz / live / announcements ----------

    public function test_curriculum_sections_lessons_types_and_reorder(): void
    {
        Storage::fake('private');
        $owner = $this->teacher();
        $course = $this->course($owner);
        $this->actingAs($owner)->post(route('teacher.courses.sections.store', $course->id),
            ['title_en' => 'Basics', 'title_ne' => 'आधार', 'is_published' => true])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('teacher.courses.sections.store', $course->id),
            ['title_en' => 'Advanced', 'title_ne' => 'उन्नत', 'is_published' => true])->assertSessionHasNoErrors();
        [$s1, $s2] = $course->sections()->orderBy('sort_order')->get();
        $this->actingAs($owner)->post(route('teacher.courses.sections.move', [$course->id, $s2->id]),
            ['direction' => 'up'])->assertSessionHasNoErrors();
        $this->assertSame($s2->id, $course->sections()->orderBy('sort_order')->first()->id);

        // PDF lesson with private file; quiz lesson needs a published test.
        $this->actingAs($owner)->post(route('teacher.courses.lessons.store', $course->id), [
            'title_en' => 'PDF notes', 'title_ne' => 'नोट', 'lesson_type' => 'pdf',
            'course_section_id' => $s1->id, 'status' => 'published',
            'file' => UploadedFile::fake()->create('notes.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $pdf = CourseLesson::where('lesson_type', 'pdf')->firstOrFail();
        Storage::disk('private')->assertExists($pdf->file_path);

        $this->actingAs($owner)->post(route('teacher.courses.lessons.store', $course->id), [
            'title_en' => 'Quiz', 'title_ne' => 'क्विज', 'lesson_type' => 'quiz', 'status' => 'published',
        ])->assertUnprocessable();
    }

    public function test_assignment_submit_grade_isolation_and_file_access(): void
    {
        Storage::fake('private');
        $owner = $this->teacher();
        $assistant = $this->teacher(Roles::ASSISTANT_TEACHER, 'assistant');
        $course = $this->publishedCourse($owner, ['access_type' => 'free', 'price' => 0]);
        $this->addInstructor($course, $assistant, 'assistant', 0);
        $student = $this->makeUser(Roles::STUDENT);
        $outsider = $this->makeUser(Roles::STUDENT);
        $this->enroll($student, $course);

        $this->actingAs($owner)->post(route('teacher.assignments.store'), [
            'course_id' => $course->id, 'title_en' => 'Homework', 'title_ne' => 'गृहकार्य', 'max_marks' => 50,
            'allow_file' => true, 'allow_text' => true, 'status' => 'published',
        ])->assertSessionHasNoErrors();
        $assignment = Assignment::firstOrFail();

        // Not enrolled cannot submit.
        $this->actingAs($outsider)->post(route('student.assignments.submit', [$course->id, $assignment->id]),
            ['text' => 'mine'])->assertForbidden();
        $this->actingAs($student)->post(route('student.assignments.submit', [$course->id, $assignment->id]), [
            'text' => 'My answer', 'file' => UploadedFile::fake()->create('hw.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $submission = $assignment->submissions()->firstOrFail();

        // File: owner + grader yes, outsider no.
        $this->actingAs($student)->get(route('student.assignment-submissions.file', $submission->id))->assertOk();
        $this->actingAs($outsider)->get(route('student.assignment-submissions.file', $submission->id))->assertForbidden();
        $this->actingAs($assistant)->get(route('teacher.assignment-submissions.file', $submission->id))->assertOk();

        // Assistant grades; marks capped; student notified; resubmit blocked.
        $this->actingAs($assistant)->post(route('teacher.assignment-submissions.grade', $submission->id),
            ['marks' => 60])->assertSessionHasErrors('marks');
        $this->actingAs($assistant)->post(route('teacher.assignment-submissions.grade', $submission->id),
            ['marks' => 45, 'feedback' => 'Good'])->assertSessionHasNoErrors();
        $this->assertSame('graded', $submission->fresh()->status);
        $this->assertGreaterThan(0, $student->fresh()->unreadNotifications()->count());
        $this->actingAs($student)->post(route('student.assignments.submit', [$course->id, $assignment->id]),
            ['text' => 'again'])->assertUnprocessable();
    }

    public function test_quiz_lesson_completes_after_submitted_attempt(): void
    {
        $owner = $this->teacher();
        $course = $this->publishedCourse($owner, ['access_type' => 'free', 'price' => 0]);
        $test = ExamTest::create(['slug' => 'quiz-'.Str::random(6), 'title_en' => 'Quiz',
            'title_ne' => 'क्विज', 'created_by' => $owner->id, 'visibility' => 'platform',
            'status' => 'published', 'duration_minutes' => 10, 'access_type' => 'free']);
        $lesson = $this->addLesson($course, ['lesson_type' => 'quiz', 'exam_test_id' => $test->id,
            'content_en' => null, 'sort_order' => 2]);
        $student = $this->makeUser(Roles::STUDENT);
        $this->enroll($student, $course);

        $version = TestVersion::create(['exam_test_id' => $test->id, 'version_number' => 1,
            'snapshot' => [], 'content_hash' => str_repeat('a', 64), 'created_by' => $owner->id]);
        ExamAttempt::create(['uuid' => (string) Str::uuid(), 'exam_test_id' => $test->id,
            'test_version_id' => $version->id, 'user_id' => $student->id, 'status' => 'submitted',
            'started_at' => now()->subMinutes(5), 'expires_at' => now()->addMinutes(5),
            'submitted_at' => now()]);

        $this->actingAs($student)->get(route('student.courses.show', $course->id))->assertOk();
        $this->assertDatabaseHas('lesson_progress', ['user_id' => $student->id,
            'course_lesson_id' => $lesson->id, 'status' => 'completed']);
    }

    public function test_live_class_join_window_enrolled_only_and_url_hidden(): void
    {
        $owner = $this->teacher();
        $course = $this->publishedCourse($owner, ['access_type' => 'free', 'price' => 0]);
        $student = $this->makeUser(Roles::STUDENT);
        $outsider = $this->makeUser(Roles::STUDENT);
        $this->enroll($student, $course);

        $live = LiveClass::create(['course_id' => $course->id, 'host_user_id' => $owner->id,
            'title_en' => 'Live now', 'starts_at' => now()->addMinutes(10),
            'ends_at' => now()->addHour(), 'meeting_url' => 'https://meet.example.com/secret-room',
            'status' => 'scheduled']);
        $future = LiveClass::create(['course_id' => $course->id, 'host_user_id' => $owner->id,
            'title_en' => 'Later', 'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addHour(), 'meeting_url' => 'https://meet.example.com/later',
            'status' => 'scheduled']);

        // Meeting URL never in student payload.
        $response = $this->actingAs($student)->get(route('student.courses.show', $course->id))->assertOk();
        $this->assertStringNotContainsString('secret-room', $response->getContent());

        $this->actingAs($student)->get(route('student.live-classes.join', $live->id))
            ->assertRedirect('https://meet.example.com/secret-room');
        $this->actingAs($student)->get(route('student.live-classes.join', $future->id))->assertForbidden();
        $this->actingAs($outsider)->get(route('student.live-classes.join', $live->id))->assertForbidden();

        // Recording only after completion, enrolled only.
        $live->update(['status' => 'completed', 'recording_url' => 'https://video.example.com/rec']);
        $this->actingAs($student)->get(route('student.live-classes.recording', $live->id))
            ->assertRedirect('https://video.example.com/rec');
        $this->actingAs($outsider)->get(route('student.live-classes.recording', $live->id))->assertForbidden();
        // Encrypted at rest.
        $raw = \DB::table('live_classes')->where('id', $live->id)->value('meeting_url');
        $this->assertStringNotContainsString('secret-room', $raw);
    }

    public function test_announcement_notifies_enrolled_only(): void
    {
        $owner = $this->teacher();
        $course = $this->publishedCourse($owner, ['access_type' => 'free', 'price' => 0]);
        $enrolled = $this->makeUser(Roles::STUDENT);
        $other = $this->makeUser(Roles::STUDENT);
        $this->enroll($enrolled, $course);

        $this->actingAs($owner)->post(route('teacher.courses.announcements.store', $course->id),
            ['title' => 'Class moved', 'body' => 'Tomorrow 7am'])->assertSessionHasNoErrors();
        $this->assertSame(1, $enrolled->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $other->fresh()->unreadNotifications()->count());
    }

    public function test_teacher_student_progress_view_and_manual_enroll_remove(): void
    {
        $owner = $this->teacher();
        $course = $this->publishedCourse($owner, ['access_type' => 'free', 'price' => 0]);
        $student = $this->makeUser(Roles::STUDENT);
        $this->actingAs($owner)->post(route('teacher.courses.enroll-student', $course->id),
            ['email' => $student->email])->assertSessionHasNoErrors();
        $enrollment = Enrollment::firstOrFail();

        $this->actingAs($owner)->get(route('teacher.courses.students', $course->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('LMS/CourseStudents')
                ->where('students.data.0.user.email', $student->email)
                ->where('students.data.0.lessons_total', 1));

        $this->actingAs($owner)->delete(route('teacher.courses.students.destroy', [$course->id, $enrollment->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $enrollment->fresh()->status);
    }

    // ---------- commission / ledger / payouts ----------

    public function test_commission_resolution_priority_and_split_math_with_assistants(): void
    {
        $owner = $this->teacher();
        $co = $this->teacher();
        $assistant = $this->teacher(Roles::ASSISTANT_TEACHER, 'assistant');
        $course = $this->publishedCourse($owner, [], 60);
        $this->addInstructor($course, $co, 'co_instructor', 40);
        $this->addInstructor($course, $assistant, 'assistant', 100);
        $service = app(CommissionService::class);

        // Platform default 30%: teacher pool 700 split 60/40; assistant shares pool by
        // revenue share when no assistant pool configured -> shares normalised.
        $split = $service->split($course->fresh(), 1000);
        $this->assertSame(300.0, $split['platform_amount']);
        $total = $split['platform_amount'] + array_sum(array_column($split['splits'], 'amount'));
        $this->assertEqualsWithDelta(1000, $total, 0.001);

        // Teacher-specific rule beats platform; course rule beats teacher.
        CommissionRule::create(['scope' => 'teacher', 'teacher_user_id' => $owner->id,
            'platform_share_percent' => 20, 'is_active' => true]);
        $this->assertSame(200.0, $service->split($course->fresh(), 1000)['platform_amount']);
        CommissionRule::create(['scope' => 'course', 'course_id' => $course->id,
            'platform_share_percent' => 10, 'assistant_share_percent' => 10, 'is_active' => true]);
        $split = $service->split($course->fresh(), 1000);
        $this->assertSame(100.0, $split['platform_amount']);
        $byUser = collect($split['splits'])->keyBy('user_id');
        // Assistant pool = 10% of gross = 100 to the only assistant.
        $this->assertSame(100.0, $byUser[$assistant->id]['amount']);
        $this->assertSame('assistant_compensation', $byUser[$assistant->id]['type']);
        // Teacher pool 800 split 60/40.
        $this->assertSame(480.0, $byUser[$owner->id]['amount']);
        $this->assertSame(320.0, $byUser[$co->id]['amount']);
        $this->assertEqualsWithDelta(1000,
            $split['platform_amount'] + array_sum(array_column($split['splits'], 'amount')), 0.001);

        // Rounding: odd gross still sums exactly.
        $split = $service->split($course->fresh(), 999.99);
        $this->assertEqualsWithDelta(999.99,
            $split['platform_amount'] + array_sum(array_column($split['splits'], 'amount')), 0.001);
    }

    public function test_manual_order_paid_generates_earnings_enrollment_idempotent_and_refund(): void
    {
        $admin = $this->makeUser(Roles::ACCOUNTANT);
        $owner = $this->teacher();
        $co = $this->teacher();
        $course = $this->publishedCourse($owner, [], 70);
        $this->addInstructor($course, $co, 'co_instructor', 30);
        $student = $this->makeUser(Roles::STUDENT);

        $this->actingAs($admin)->post(route('admin.finance.manual-orders.store'), [
            'email' => $student->email, 'course_id' => $course->id,
            'payment_method' => 'bank', 'mark_paid' => true,
        ])->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertSame('paid', $order->status);
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id,
            'course_id' => $course->id, 'status' => 'active']);
        // 1000 gross: platform 300, owner 490, co 210.
        $this->assertSame(490.0, (float) FinancialTransaction::where('beneficiary_user_id', $owner->id)
            ->where('type', 'teacher_earning')->value('amount'));
        $this->assertSame(210.0, (float) FinancialTransaction::where('beneficiary_user_id', $co->id)
            ->where('type', 'teacher_earning')->value('amount'));
        $count = FinancialTransaction::count();

        // Idempotent second mark-paid.
        app(EarningsService::class)->markOrderPaid($order->fresh());
        $this->assertSame($count, FinancialTransaction::count());

        // Ledger immutable.
        $row = FinancialTransaction::firstOrFail();
        try {
            $row->update(['amount' => 1]);
            $this->fail('Ledger update should throw');
        } catch (\RuntimeException) {
            $this->assertTrue(true);
        }
        try {
            $row->delete();
            $this->fail('Ledger delete should throw');
        } catch (\RuntimeException) {
            $this->assertTrue(true);
        }

        // Refund reverses and cancels enrollment.
        $this->actingAs($admin)->post(route('admin.finance.orders.refund', $order->id))
            ->assertSessionHasNoErrors();
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame('cancelled', Enrollment::firstOrFail()->status);
        $this->assertSame(0.0, (float) FinancialTransaction::where('beneficiary_user_id', $owner->id)->sum('amount'));
    }

    public function test_earnings_isolation_between_teachers(): void
    {
        $owner = $this->teacher();
        $co = $this->teacher();
        $course = $this->publishedCourse($owner, [], 50);
        $this->addInstructor($course, $co, 'co_instructor', 50);
        $student = $this->makeUser(Roles::STUDENT);
        $order = Order::create(['user_id' => $student->id, 'order_number' => 'ORD-T1',
            'item_type' => 'course', 'item_id' => $course->id, 'amount' => 1000,
            'currency' => 'NPR', 'status' => 'pending']);
        app(EarningsService::class)->markOrderPaid($order);

        $response = $this->actingAs($co)->get(route('teacher.earnings.index'))->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->component('Teacher/Earnings')
            ->where('balances.pending', 350)
            ->has('transactions.data', 1)
            ->where('transactions.data.0.amount', 350));
        $this->assertStringNotContainsString($owner->email, $response->getContent());

        // Student cannot reach teacher earnings at all.
        $this->actingAs($student)->get(route('teacher.earnings.index'))->assertForbidden();
    }

    public function test_payout_minimum_balance_pending_cap_and_admin_pay(): void
    {
        $owner = $this->teacher();
        $course = $this->publishedCourse($owner);
        $student = $this->makeUser(Roles::STUDENT);
        $order = Order::create(['user_id' => $student->id, 'order_number' => 'ORD-T2',
            'item_type' => 'course', 'item_id' => $course->id, 'amount' => 2000,
            'currency' => 'NPR', 'status' => 'pending']);
        app(EarningsService::class)->markOrderPaid($order);
        // Owner earning 1400 pending inside refund window: not yet available.
        $this->actingAs($owner)->post(route('teacher.payouts.store'), [
            'amount' => 600, 'method' => 'bank', 'account_name' => 'Owner',
            'account_number' => '1234567890',
        ])->assertUnprocessable();

        // Mature the earning.
        FinancialTransaction::where('beneficiary_user_id', $owner->id)
            ->update(['available_at' => now()->subDay()]);
        // Below minimum.
        $this->actingAs($owner)->post(route('teacher.payouts.store'), [
            'amount' => 100, 'method' => 'bank', 'account_name' => 'Owner',
            'account_number' => '1234567890',
        ])->assertUnprocessable();
        // Valid 1000, then pending cap blocks another 500 (only 400 left).
        $this->actingAs($owner)->post(route('teacher.payouts.store'), [
            'amount' => 1000, 'method' => 'esewa', 'account_name' => 'Owner',
            'account_number' => '9841000000',
        ])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('teacher.payouts.store'), [
            'amount' => 500, 'method' => 'esewa', 'account_name' => 'Owner',
            'account_number' => '9841000000',
        ])->assertUnprocessable();

        $payout = PayoutRequest::firstOrFail();
        $raw = \DB::table('payout_requests')->where('id', $payout->id)->value('account_number');
        $this->assertStringNotContainsString('9841000000', $raw);
        $this->assertStringEndsWith('0000', $payout->maskedAccount());

        $accountant = $this->makeUser(Roles::ACCOUNTANT);
        $this->actingAs($accountant)->post(route('admin.payouts.review', $payout->id),
            ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($accountant)->post(route('admin.payouts.review', $payout->id),
            ['action' => 'pay'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $payout->fresh()->status);
        $balances = app(EarningsService::class)->balances($owner);
        $this->assertSame(1000.0, $balances['paid_out']);
        $this->assertSame(400.0, $balances['available']);
        $this->assertDatabaseHas('financial_transactions', ['type' => 'payout',
            'beneficiary_user_id' => $owner->id, 'amount' => -1000]);
    }
}
