<?php

namespace App\Domain\Identity;

use App\Domain\Examination\TestBuilderService;
use App\Domain\QuestionBank\QuestionService;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Course;
use App\Models\CourseInstructor;
use App\Models\CourseLesson;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExamTest;
use App\Models\HomepageBanner;
use App\Models\LiveClass;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\Question;
use App\Models\ResourceCategory;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TestQuestion;
use App\Models\Topic;
use App\Domain\Institution\InstitutionService;
use App\Models\ExaminationSchedule;
use App\Models\StudentGroup;
use App\Models\Coupon;
use App\Models\PackageItem;
use App\Models\ProductPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Env-gated demo accounts + minimal labeled demo content.
 *
 * OFF by default. Only runs when DEMO_ACCOUNTS_ENABLED=true AND
 * DEMO_ACCOUNT_PASSWORD is set (>= 10 chars) — see config/identity.php.
 * Invoked on web requests by EnsureDemoAccounts middleware (the Vercel
 * api/index.php fallback seeds the DB + Super Admin first, then Laravel
 * boots and this runs on the first request of each instance).
 *
 * WARNING: includes a demo Super Admin with FULL power while demo
 * mode is on — anyone with the shared demo password can use it.
 * Disable demo mode before real users/data. The real SUPER_ADMIN_*
 * env account is separate and unchanged.
 * Idempotent by email/slug/code; password is reset from env whenever
 * it changes (same rotation model as the Super Admin bootstrap).
 * Disable before real users: DEMO_ACCOUNTS_ENABLED=false + redeploy.
 */
class DemoAccounts
{
    public const COURSE_SLUG = 'demo-course-getting-started';
    public const TEST_SLUG = 'demo-practice-test';
    public const SUBJECT_SLUG = 'demo-general-knowledge';
    public const ORG_SLUG = 'demo-institute';
    public const GROUP_CODE = 'DEMO-BATCH-1';
    /** Rich demo content anchors (marker existence check). */
    public const RICH_COURSE_SLUG = 'demo-loksewa-kharidar-course';
    public const LIVE_NOW_TITLE = 'Demo Live: Loksewa GK Revision';

    /** @return list<array{label:string,email:string,name:string,roles:list<string>,teacher_type:?string}> */
    public static function definitions(): array
    {
        return [
            // WARNING: demo Super Admin has full power while demo mode
            // is on — anyone with the shared demo password can use it.
            // Disable demo mode before real users/data. This is separate
            // from the real SUPER_ADMIN_* env account, which is unchanged.
            ['label' => 'Super Admin (Demo)', 'email' => 'superadmin@demo.parikshyamantra.local', 'name' => 'Demo Super Admin', 'roles' => [Roles::SUPER_ADMIN], 'teacher_type' => null],
            ['label' => 'Student', 'email' => 'student@demo.parikshyamantra.local', 'name' => 'Demo Student', 'roles' => [Roles::STUDENT], 'teacher_type' => null],
            ['label' => 'Internal Teacher', 'email' => 'teacher@demo.parikshyamantra.local', 'name' => 'Demo Internal Teacher', 'roles' => [Roles::INTERNAL_TEACHER], 'teacher_type' => TeacherProfile::TYPE_INTERNAL],
            ['label' => 'External Teacher', 'email' => 'external@demo.parikshyamantra.local', 'name' => 'Demo External Teacher', 'roles' => [Roles::EXTERNAL_TEACHER], 'teacher_type' => TeacherProfile::TYPE_EXTERNAL],
            ['label' => 'Assistant Teacher', 'email' => 'assistant@demo.parikshyamantra.local', 'name' => 'Demo Assistant Teacher', 'roles' => [Roles::ASSISTANT_TEACHER], 'teacher_type' => TeacherProfile::TYPE_ASSISTANT],
            ['label' => 'Academic Reviewer', 'email' => 'reviewer@demo.parikshyamantra.local', 'name' => 'Demo Academic Reviewer', 'roles' => [Roles::ACADEMIC_REVIEWER, Roles::QUESTION_REVIEWER], 'teacher_type' => TeacherProfile::TYPE_ACADEMIC_REVIEWER],
            ['label' => 'Institution Owner', 'email' => 'institution@demo.parikshyamantra.local', 'name' => 'Demo Institution Owner', 'roles' => [Roles::INSTITUTION_OWNER], 'teacher_type' => null],
            ['label' => 'Academic / Examination Manager', 'email' => 'manager@demo.parikshyamantra.local', 'name' => 'Demo Manager', 'roles' => [Roles::ACADEMIC_MANAGER, Roles::EXAMINATION_MANAGER], 'teacher_type' => null],
        ];
    }

    public static function enabled(): bool
    {
        return (bool) config('identity.demo.enabled')
            && strlen((string) config('identity.demo.password')) >= 10;
    }

    /** Data for the login-page demo panel; null when disabled. */
    public static function panelData(): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        return [
            'password' => (string) config('identity.demo.password'),
            'accounts' => array_map(
                fn (array $d) => ['label' => $d['label'], 'email' => $d['email']],
                self::definitions()
            ),
        ];
    }

    private static bool $doneThisProcess = false;

    /**
     * Create-or-update demo accounts + content. Returns true when demo
     * mode is enabled and ensured. Safe to call on every request: a
     * per-instance marker (temp file keyed by password + DB) plus an
     * existence check keeps warm requests cheap, while a fresh
     * instance/database always re-runs.
     */
    public function ensure(bool $force = false): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $password = (string) config('identity.demo.password');
        $marker = sys_get_temp_dir().'/pm-demo-rich-v2-'.hash('sha256', $password.'|'.config('database.default').'|'.(string) config('database.connections.'.config('database.default').'.database'));

        if (! $force) {
            if (self::$doneThisProcess) {
                return true;
            }
            // Rich-content slug check makes warm instances from the old
            // marker re-run once; the live-now window check re-runs ensure
            // (refreshing relative live-class times) once that class ends.
            if (is_file($marker)
                && User::where('email', 'student@demo.parikshyamantra.local')->exists()
                && ExamTest::where('slug', self::TEST_SLUG)->where('status', 'published')->exists()
                && Course::where('slug', self::RICH_COURSE_SLUG)->where('status', 'published')->exists()
                && LiveClass::where('title_en', self::LIVE_NOW_TITLE)->where('ends_at', '>', now())->exists()
                && StudentGroup::where('code', self::GROUP_CODE)->exists()) {
                self::$doneThisProcess = true;

                return true;
            }
        }

        DB::transaction(function () use ($password) {
            $users = [];
            foreach (self::definitions() as $def) {
                $users[$def['email']] = $this->ensureUser($def, $password);
            }

            $this->ensureOrganization(
                $users['institution@demo.parikshyamantra.local'],
                $users['student@demo.parikshyamantra.local'],
                $users['teacher@demo.parikshyamantra.local'],
            );
            $this->ensureContent(
                $users['teacher@demo.parikshyamantra.local'],
                $users['reviewer@demo.parikshyamantra.local'],
                $users['manager@demo.parikshyamantra.local'],
                $users['student@demo.parikshyamantra.local'],
            );
            $this->ensureRichDemoContent($users, $password);
        });

        @file_put_contents($marker, now()->toIso8601String());
        self::$doneThisProcess = true;

        return true;
    }

    private function ensureUser(array $def, string $password): User
    {
        $user = User::firstOrNew(['email' => $def['email']]);
        $user->name = $def['name'];
        $user->status = 'active';
        $user->suspended_at = null;
        $user->suspension_reason = null;
        $user->email_verified_at ??= now();
        // Demo accounts skip mobile onboarding/verification prompts.
        $user->onboarding_completed_at ??= now();
        $user->terms_accepted_at ??= now();
        $user->preferred_language ??= 'en';
        if (! $user->exists || ! Hash::check($password, (string) $user->password)) {
            $user->password = Hash::make($password);
        }
        $user->save();

        // Exact demo roles only (incl. demo Super Admin — see warning above).
        $user->syncRoles($def['roles']);

        if ($def['teacher_type']) {
            TeacherProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'teacher_type' => $def['teacher_type'],
                    'type' => $def['teacher_type'],
                    'slug' => 'demo-'.Str::before($def['email'], '@').'-teacher',
                    'headline_en' => 'Demo teacher profile (testing only)',
                    'headline_ne' => 'डेमो शिक्षक प्रोफाइल',
                    'headline' => 'Demo teacher profile (testing only)',
                    'bio_en' => 'Demo account for testing ParikshyaMantra. Not a real teacher.',
                    'bio_ne' => 'परीक्षणका लागि डेमो खाता।',
                    'bio' => 'Demo account for testing ParikshyaMantra. Not a real teacher.',
                    'qualification' => 'Demo qualification',
                    'experience_years' => 5,
                    'is_verified' => true,
                    'verification_status' => 'verified',
                    'verified_at' => now(),
                    'is_public' => true,
                ]
            );
        }

        return $user->fresh();
    }

    private function ensureOrganization(User $owner, User $student, User $teacher): Organization
    {
        $org = Organization::updateOrCreate(
            ['slug' => self::ORG_SLUG],
            [
                'name' => 'Demo Institute',
                'type' => 'institution',
                'status' => 'active',
                'owner_user_id' => $owner->id,
                'email' => 'institution@demo.parikshyamantra.local',
                'district' => 'Kathmandu',
                'province' => 'Bagmati',
                'description' => 'Demo institution for testing only.',
                'description_en' => 'Demo institution for testing only. Not a real institute.',
                'description_ne' => 'परीक्षणका लागि मात्र डेमो संस्था।',
                'verification_status' => 'verified',
                'verified_at' => now(),
                'is_public' => true,
            ]
        );

        // Phase 8: system roles, members, demo batch, schedule, Free plan.
        $service = app(InstitutionService::class);
        $service->ensureSystemRoles($org);
        $service->attachMember($org, $owner, 'owner');
        $service->attachMember($org, $student, 'student');
        $service->attachMember($org, $teacher, 'teacher');
        $service->assignFreeTrial($org);

        $group = StudentGroup::withTrashed()->updateOrCreate(
            ['organization_id' => $org->id, 'code' => self::GROUP_CODE],
            [
                'name_en' => 'Demo Batch 1',
                'name_ne' => 'डेमो ब्याच १',
                'description' => 'Demo batch for testing only.',
                'starts_on' => now()->subDays(7)->toDateString(),
                'ends_on' => now()->addDays(60)->toDateString(),
                'status' => 'active',
                'deleted_at' => null,
            ]
        );
        DB::table('group_students')->updateOrInsert(
            ['student_group_id' => $group->id, 'user_id' => $student->id],
            ['joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]
        );
        DB::table('group_teachers')->updateOrInsert(
            ['student_group_id' => $group->id, 'user_id' => $teacher->id],
            ['is_lead' => true, 'created_at' => now(), 'updated_at' => now()]
        );

        $schedule = ExaminationSchedule::where('organization_id', $org->id)
            ->where('title', 'Demo Batch Mock Examination')->first();
        $startsAt = now()->addDays(7)->setTime(10, 0);
        if (! $schedule) {
            ExaminationSchedule::create([
                'organization_id' => $org->id,
                'student_group_id' => $group->id,
                'title' => 'Demo Batch Mock Examination',
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addHours(2),
                'venue' => 'Demo Institute, Kathmandu',
                'mode' => 'offline',
                'instructions' => 'Demo schedule for testing only. Bring your admit card.',
                'status' => 'scheduled',
                'created_by' => $owner->id,
            ]);
        } elseif ($schedule->starts_at->isPast()) {
            $schedule->update(['starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addHours(2),
                'status' => 'scheduled']);
        }

        return $org;
    }

    private function ensureContent(User $teacher, User $reviewer, User $manager, User $student): void
    {
        $subject = Subject::withTrashed()->updateOrCreate(
            ['slug' => self::SUBJECT_SLUG],
            [
                'name_en' => 'Demo General Knowledge',
                'name_ne' => 'डेमो सामान्य ज्ञान',
                'code' => 'DEMO-GK',
                'description_en' => 'Demo subject for testing only.',
                'description_ne' => 'परीक्षणका लागि डेमो विषय।',
                'is_active' => true,
                'deleted_at' => null,
            ]
        );

        // --- Demo course (published, free) + section + 2 text lessons ---
        $course = Course::withTrashed()->updateOrCreate(
            ['slug' => self::COURSE_SLUG],
            [
                'title_en' => 'Demo Course: Getting Started',
                'title_ne' => 'डेमो कोर्स: सुरुवात',
                'description_en' => 'Demo course for testing the student and teacher portals.',
                'description_ne' => 'परीक्षणका लागि डेमो कोर्स।',
                'subject_id' => $subject->id,
                'teacher_id' => $teacher->id,
                'owner_user_id' => $teacher->id,
                'owner_type' => 'teacher',
                'level' => 'all',
                'language_mode' => 'bilingual',
                'access_type' => 'free',
                'price' => null,
                'status' => 'published',
                'published_at' => now(),
                'certificate_enabled' => true,
                'deleted_at' => null,
            ]
        );

        CourseInstructor::updateOrCreate(
            ['course_id' => $course->id, 'user_id' => $teacher->id],
            [
                'instructor_role' => 'owner',
                'revenue_share_percent' => 100,
                'can_edit' => true,
                'can_manage_students' => true,
                'can_grade' => true,
                'can_view_course_earnings' => true,
                'status' => 'active',
                'responded_at' => now(),
            ]
        );

        $section = CourseSection::withTrashed()->updateOrCreate(
            ['course_id' => $course->id, 'title_en' => 'Demo Section 1'],
            ['title_ne' => 'डेमो खण्ड १', 'sort_order' => 1, 'is_published' => true, 'deleted_at' => null]
        );

        foreach ([
            ['Demo Lesson 1: Welcome', 'डेमो पाठ १: स्वागत छ', 'Welcome to the demo course. This is demo content for testing only.'],
            ['Demo Lesson 2: How Practice Tests Work', 'डेमो पाठ २: अभ्यास परीक्षा', 'Open the demo practice test from your student portal and try answering. Demo content only.'],
        ] as $i => [$titleEn, $titleNe, $body]) {
            CourseLesson::withTrashed()->updateOrCreate(
                ['course_id' => $course->id, 'title_en' => $titleEn],
                [
                    'course_section_id' => $section->id,
                    'title_ne' => $titleNe,
                    'description_en' => 'Demo lesson.',
                    'lesson_type' => 'text',
                    'content_en' => $body,
                    'content_ne' => 'यो परीक्षणका लागि डेमो सामग्री हो।',
                    'body_en' => $body,
                    'body_ne' => 'यो परीक्षणका लागि डेमो सामग्री हो।',
                    'duration_minutes' => 5,
                    'sort_order' => $i + 1,
                    'is_free_preview' => $i === 0,
                    'status' => 'published',
                    'deleted_at' => null,
                ]
            );
        }

        Enrollment::updateOrCreate(
            ['user_id' => $student->id, 'course_id' => $course->id],
            ['status' => 'active', 'enrolled_at' => now()]
        );

        // --- Demo practice test (published, free) via real services ---
        $questions = $this->ensureQuestions($teacher, $reviewer, $manager, $subject);

        $test = ExamTest::withTrashed()->firstOrNew(['slug' => self::TEST_SLUG]);
        $test->forceFill([
            'title_en' => 'Demo Practice Test',
            'title_ne' => 'डेमो अभ्यास परीक्षा',
            'description_en' => 'Demo practice test for testing only.',
            'description_ne' => 'परीक्षणका लागि डेमो अभ्यास परीक्षा।',
            'instructions_en' => 'Answer all demo questions.',
            'instructions_ne' => 'सबै डेमो प्रश्नको उत्तर दिनुहोस्।',
            'created_by' => $teacher->id,
            'visibility' => 'platform',
            'test_type' => 'practice',
            'duration_minutes' => 10,
            'passing_percentage' => 40,
            'negative_marking_mode' => 'none',
            'question_count_target' => count($questions),
            'max_attempts' => null,
            'access_type' => 'free',
            'price' => null,
            'result_visibility' => 'immediate',
            'answer_key_release' => 'after_result',
            'language_mode' => 'bilingual',
            'deleted_at' => null,
        ]);
        if (! $test->exists) {
            $test->status = 'draft';
            $test->current_version = 0;
        }
        $test->save();

        foreach ($questions as $i => $question) {
            TestQuestion::updateOrCreate(
                ['exam_test_id' => $test->id, 'question_id' => $question->id],
                ['sort_order' => $i + 1, 'source' => 'manual']
            );
        }

        if ($test->status !== 'published' || ! $test->published_version_id) {
            app(TestBuilderService::class)->publish($test->fresh(), $manager);
        }

        // --- Demo commerce (Phase 9): paid mock test + package + coupon ---
        $paidTest = ExamTest::withTrashed()->firstOrNew(['slug' => 'demo-paid-mock-test']);
        $paidTest->forceFill([
            'title_en' => 'Demo Paid Mock Test', 'title_ne' => 'डेमो सशुल्क मक परीक्षा',
            'description_en' => 'Demo paid test for testing checkout and manual payment verification.',
            'description_ne' => 'परीक्षणका लागि डेमो सशुल्क परीक्षा।',
            'instructions_en' => 'Answer all demo questions.', 'instructions_ne' => 'सबै डेमो प्रश्नको उत्तर दिनुहोस्।',
            'created_by' => $teacher->id, 'visibility' => 'platform', 'test_type' => 'mock',
            'duration_minutes' => 10, 'passing_percentage' => 40, 'negative_marking_mode' => 'none',
            'question_count_target' => count($questions), 'max_attempts' => null,
            'access_type' => 'paid', 'price' => 299, 'currency' => 'NPR',
            'result_visibility' => 'immediate', 'answer_key_release' => 'after_result',
            'language_mode' => 'bilingual', 'deleted_at' => null,
        ]);
        if (! $paidTest->exists) { $paidTest->status = 'draft'; $paidTest->current_version = 0; }
        $paidTest->save();
        foreach ($questions as $i => $question) {
            TestQuestion::updateOrCreate(
                ['exam_test_id' => $paidTest->id, 'question_id' => $question->id],
                ['sort_order' => $i + 1, 'source' => 'manual']);
        }
        if ($paidTest->status !== 'published' || ! $paidTest->published_version_id) {
            app(TestBuilderService::class)->publish($paidTest->fresh(), $manager);
        }

        $package = ProductPackage::withTrashed()->updateOrCreate(
            ['slug' => 'demo-test-package'],
            ['type' => 'test_package', 'title_en' => 'Demo Test Package',
             'title_ne' => 'डेमो परीक्षा प्याकेज',
             'description_en' => 'Demo package (testing only): demo paid mock test + demo practice test.',
             'description_ne' => 'परीक्षणका लागि डेमो प्याकेज।',
             'price' => 499, 'compare_price' => 699, 'currency' => 'NPR',
             'validity_days' => 90, 'status' => 'published',
             'created_by' => $teacher->id, 'deleted_at' => null]);
        PackageItem::updateOrCreate(
            ['package_id' => $package->id, 'item_type' => 'exam_test', 'item_id' => $paidTest->id],
            ['sort_order' => 1]);
        PackageItem::updateOrCreate(
            ['package_id' => $package->id, 'item_type' => 'exam_test', 'item_id' => $test->id],
            ['sort_order' => 2]);

        Coupon::updateOrCreate(['code' => 'DEMO10'],
            ['type' => 'percent', 'value' => 10, 'applies_to' => 'all', 'is_active' => true,
             'per_user_limit' => 5]);

        $this->ensureDemoAttempt($student, $test->fresh());
        $this->ensurePhase10Content($teacher, $manager);
    }



    /**
     * Rich labeled Demo content so every homepage section is full:
     * extra demo teachers, examinations/subjects/topics, 6 courses,
     * 7 live classes (times refreshed relative to now on each ensure
     * run), 12 extra questions, 6 mock tests, 6 materials, 5 notices,
     * +2 blog / +2 current affairs, +1 package, +1 banner.
     * Idempotent by slug/code/title. Runs inside ensure()'s transaction.
     * Course thumbnails stay null: CourseCard has a gradient fallback
     * and /storage URLs are unreliable on ephemeral Vercel storage.
     *
     * @param  array<string, User>  $users  panel demo users by email
     */
    private function ensureRichDemoContent(array $users, string $password): void
    {
        $teacher = $users['teacher@demo.parikshyamantra.local'];
        $reviewer = $users['reviewer@demo.parikshyamantra.local'];
        $manager = $users['manager@demo.parikshyamantra.local'];
        $student = $users['student@demo.parikshyamantra.local'];

        // --- 2 extra demo teachers (NOT in the login panel definitions) ---
        $instructors = ['teacher' => $teacher];
        foreach ([
            ['teacher2', 'Demo Banking Teacher', 'Demo Banking & Finance instructor (testing only)',
                'डेमो बैंकिङ तथा वित्त प्रशिक्षक', 'Banking, Finance, Accounting', 8],
            ['teacher3', 'Demo IQ & GK Teacher', 'Demo IQ, Reasoning & General Knowledge instructor (testing only)',
                'डेमो IQ, तर्क तथा सामान्य ज्ञान प्रशिक्षक', 'IQ, Reasoning, General Knowledge', 6],
        ] as [$key, $name, $headlineEn, $headlineNe, $subjects, $years]) {
            $user = $this->ensureUser([
                'label' => $name, 'email' => $key.'@demo.parikshyamantra.local', 'name' => $name,
                'roles' => [Roles::EXTERNAL_TEACHER], 'teacher_type' => TeacherProfile::TYPE_EXTERNAL,
            ], $password);
            TeacherProfile::where('user_id', $user->id)->update([
                'headline_en' => $headlineEn, 'headline_ne' => $headlineNe, 'headline' => $headlineEn,
                'subjects' => $subjects, 'experience_years' => $years,
                'is_verified' => true, 'verification_status' => 'verified', 'is_public' => true,
            ]);
            $instructors[$key] = $user;
        }

        // --- Examination categories (seeded slugs; created only if missing,
        //     e.g. a test DB that never ran ExaminationCategorySeeder) ---
        $categories = [];
        foreach ([
            'government-loksewa' => ['Government & Loksewa', 'सरकारी तथा लोकसेवा', 10],
            'banking-finance' => ['Banking & Finance', 'बैंकिङ तथा वित्त', 20],
            'security-forces' => ['Security Forces', 'सुरक्षा निकाय', 30],
            'teaching' => ['Teaching', 'शिक्षण', 40],
            'entrance-examinations' => ['Entrance Examinations', 'प्रवेश परीक्षा', 80],
        ] as $slug => [$nameEn, $nameNe, $sort]) {
            $category = ExaminationCategory::withTrashed()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $nameEn, 'name_ne' => $nameNe, 'sort_order' => $sort, 'is_active' => true]
            );
            if ($category->trashed()) {
                $category->restore();
            }
            $categories[$slug] = $category;
        }

        // --- Subjects + topics (GK subject already exists from ensureContent) ---
        $subjects = [];
        $topics = [];
        foreach ([
            [self::SUBJECT_SLUG, 'Demo General Knowledge', 'डेमो सामान्य ज्ञान', 'DEMO-GK',
                [['demo-nepal-geography', 'Demo: Geography of Nepal', 'डेमो: नेपालको भूगोल'],
                 ['demo-nepal-history-culture', 'Demo: History & Culture', 'डेमो: इतिहास तथा संस्कृति']]],
            ['demo-english', 'Demo English', 'डेमो अङ्ग्रेजी', 'DEMO-ENG',
                [['demo-english-grammar', 'Demo: Grammar Basics', 'डेमो: व्याकरण आधार'],
                 ['demo-english-vocabulary', 'Demo: Vocabulary', 'डेमो: शब्दभण्डार']]],
            ['demo-mathematics-iq', 'Demo Mathematics & IQ', 'डेमो गणित तथा IQ', 'DEMO-MATH',
                [['demo-arithmetic', 'Demo: Arithmetic', 'डेमो: अङ्कगणित'],
                 ['demo-iq-reasoning', 'Demo: IQ & Reasoning', 'डेमो: IQ तथा तर्क']]],
            ['demo-banking-awareness', 'Demo Banking Awareness', 'डेमो बैंकिङ जानकारी', 'DEMO-BANK',
                [['demo-central-bank', 'Demo: Central Bank & NRB', 'डेमो: केन्द्रीय बैंक तथा राष्ट्र बैंक'],
                 ['demo-banking-services', 'Demo: Banking Services', 'डेमो: बैंकिङ सेवा']]],
            ['demo-science', 'Demo Science', 'डेमो विज्ञान', 'DEMO-SCI',
                [['demo-general-science', 'Demo: General Science', 'डेमो: सामान्य विज्ञान'],
                 ['demo-health-environment', 'Demo: Health & Environment', 'डेमो: स्वास्थ्य तथा वातावरण']]],
        ] as [$slug, $nameEn, $nameNe, $code, $topicDefs]) {
            $subject = Subject::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                ['name_en' => $nameEn, 'name_ne' => $nameNe, 'code' => $code,
                 'description_en' => 'Demo subject for testing only.',
                 'description_ne' => 'परीक्षणका लागि डेमो विषय।', 'is_active' => true]
            );
            if ($subject->trashed()) {
                $subject->restore();
            }
            $subjects[$slug] = $subject;
            foreach ($topicDefs as $i => [$topicSlug, $topicEn, $topicNe]) {
                $topic = Topic::withTrashed()->updateOrCreate(
                    ['subject_id' => $subject->id, 'slug' => $topicSlug],
                    ['name_en' => $topicEn, 'name_ne' => $topicNe, 'sort_order' => $i + 1, 'is_active' => true]
                );
                if ($topic->trashed()) {
                    $topic->restore();
                }
                $topics[$slug.'/'.$topicSlug] = $topic;
            }
        }

        // --- Examinations ---
        $examinations = [];
        foreach ([
            ['demo-loksewa-kharidar', 'Demo Loksewa Kharidar', 'डेमो लोकसेवा खरिदार', 'government-loksewa', 'DEMO-EX-KHARIDAR'],
            ['demo-banking-assistant', 'Demo Banking Assistant', 'डेमो बैंकिङ सहायक', 'banking-finance', 'DEMO-EX-BANKING'],
            ['demo-tsc-secondary-teacher', 'Demo TSC Secondary Teacher', 'डेमो शिक्षक सेवा आयोग माध्यमिक शिक्षक', 'teaching', 'DEMO-EX-TSC'],
            ['demo-cee-entrance', 'Demo CEE Entrance', 'डेमो CEE प्रवेश परीक्षा', 'entrance-examinations', 'DEMO-EX-CEE'],
            ['demo-nepal-police-constable', 'Demo Nepal Police Constable', 'डेमो नेपाल प्रहरी जवान', 'security-forces', 'DEMO-EX-POLICE'],
        ] as $i => [$slug, $nameEn, $nameNe, $categorySlug, $code]) {
            $examination = Examination::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                ['name_en' => $nameEn, 'name_ne' => $nameNe, 'code' => $code,
                 'examination_category_id' => $categories[$categorySlug]->id,
                 'description_en' => 'Demo examination for testing only — not an official examination listing.',
                 'description_ne' => 'परीक्षणका लागि मात्र डेमो परीक्षा।',
                 'mode' => 'both', 'sort_order' => ($i + 1) * 10, 'is_active' => true]
            );
            if ($examination->trashed()) {
                $examination->restore();
            }
            $examinations[$slug] = $examination;
        }

        $courses = $this->ensureRichDemoCourses($instructors, $categories, $examinations, $subjects, $student);
        $this->ensureRichDemoLiveClasses($courses, $instructors);
        $this->ensureRichDemoTestsAndMore($teacher, $reviewer, $manager, $instructors, $categories, $examinations, $subjects, $topics, $courses);
    }

    /**
     * 6 published demo courses (2 sections, 4–6 text lessons each,
     * first lesson free preview). Demo student enrolled in Loksewa + GK.
     *
     * @return array<string, Course> by slug
     */
    private function ensureRichDemoCourses(array $instructors, array $categories, array $examinations, array $subjects, User $student): array
    {
        $defs = [
            // slug, title_en, title_ne, category, examination, subject, instructor, level, price, compare, sections
            [self::RICH_COURSE_SLUG, 'Demo Loksewa Kharidar Complete Course', 'डेमो लोकसेवा खरिदार पूर्ण कोर्स',
                'government-loksewa', 'demo-loksewa-kharidar', self::SUBJECT_SLUG, 'teacher', 'beginner', 2999, 4999,
                [['Demo Foundations', 'डेमो आधार', ['Syllabus Overview & Study Plan', 'Geography of Nepal Basics', 'Constitution Highlights']],
                 ['Demo Practice & Revision', 'डेमो अभ्यास तथा दोहोर्‍याइ', ['Previous-Year Question Practice', 'Timed Mock Strategy', 'Final Revision Checklist']]]],
            ['demo-banking-assistant-course', 'Demo Banking Assistant Course', 'डेमो बैंकिङ सहायक कोर्स',
                'banking-finance', 'demo-banking-assistant', 'demo-banking-awareness', 'teacher2', 'beginner', 2499, 3999,
                [['Demo Banking Foundations', 'डेमो बैंकिङ आधार', ['Role of Nepal Rastra Bank', 'Types of Bank Accounts', 'KYC & Customer Service']],
                 ['Demo Practice & Revision', 'डेमो अभ्यास तथा दोहोर्‍याइ', ['Numerical Ability Practice', 'Banking Terms Revision']]]],
            ['demo-tsc-secondary-teaching-course', 'Demo TSC Secondary Teaching Course', 'डेमो शिक्षक सेवा आयोग माध्यमिक कोर्स',
                'teaching', 'demo-tsc-secondary-teacher', 'demo-english', 'teacher', 'intermediate', 1999, 2999,
                [['Demo Teaching Foundations', 'डेमो शिक्षण आधार', ['Education Act Overview', 'Classroom Management Basics']],
                 ['Demo Practice & Revision', 'डेमो अभ्यास तथा दोहोर्‍याइ', ['Subject Teaching Methods', 'Model Question Practice', 'Interview Preparation Tips']]]],
            ['demo-cee-entrance-course', 'Demo CEE Entrance Course', 'डेमो CEE प्रवेश कोर्स',
                'entrance-examinations', 'demo-cee-entrance', 'demo-science', 'teacher3', 'intermediate', 3999, 5999,
                [['Demo Science Foundations', 'डेमो विज्ञान आधार', ['Biology Core Concepts', 'Chemistry Core Concepts', 'Physics Core Concepts']],
                 ['Demo Practice & Revision', 'डेमो अभ्यास तथा दोहोर्‍याइ', ['MAT Reasoning Practice', 'Full Mock Review']]]],
            ['demo-nepal-police-preparation-course', 'Demo Nepal Police Preparation Course', 'डेमो नेपाल प्रहरी तयारी कोर्स',
                'security-forces', 'demo-nepal-police-constable', self::SUBJECT_SLUG, 'teacher3', 'beginner', 1499, 2499,
                [['Demo Preparation Foundations', 'डेमो तयारी आधार', ['Written Exam Overview', 'GK for Police Exams']],
                 ['Demo Practice & Revision', 'डेमो अभ्यास तथा दोहोर्‍याइ', ['IQ Practice Set', 'Physical Test Guidance (Demo)']]]],
            ['demo-gk-iq-foundation-course', 'Demo GK + IQ Foundation', 'डेमो सामान्य ज्ञान + IQ आधार',
                'government-loksewa', 'demo-loksewa-kharidar', 'demo-mathematics-iq', 'teacher3', 'all', null, null,
                [['Demo GK Foundations', 'डेमो सामान्य ज्ञान आधार', ['Nepal at a Glance', 'World GK Essentials']],
                 ['Demo IQ Foundations', 'डेमो IQ आधार', ['Number Series Basics', 'Verbal Reasoning Basics', 'Daily Practice Routine']]]],
        ];

        $courses = [];
        foreach ($defs as $i => [$slug, $titleEn, $titleNe, $categorySlug, $examSlug, $subjectSlug, $instructorKey, $level, $price, $compare, $sections]) {
            $instructor = $instructors[$instructorKey];
            $course = Course::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                ['title_en' => $titleEn, 'title_ne' => $titleNe,
                 'description_en' => 'Demo course for testing only. Structured demo lessons, practice and revision for the homepage and catalogue.',
                 'description_ne' => 'परीक्षणका लागि मात्र डेमो कोर्स।',
                 'examination_id' => $examinations[$examSlug]->id,
                 'examination_category_id' => $categories[$categorySlug]->id,
                 'subject_id' => $subjects[$subjectSlug]->id,
                 'teacher_id' => $instructor->id, 'owner_user_id' => $instructor->id, 'owner_type' => 'teacher',
                 'level' => $level, 'language_mode' => 'bilingual',
                 'access_type' => $price === null ? 'free' : 'paid',
                 'price' => $price, 'compare_at_price' => $compare, 'currency' => 'NPR',
                 'status' => 'published', 'published_at' => now()->subDays(6 - $i),
                 'certificate_enabled' => true, 'sort_order' => 10 + $i, 'deleted_at' => null]
            );
            $courses[$slug] = $course;

            CourseInstructor::updateOrCreate(
                ['course_id' => $course->id, 'user_id' => $instructor->id],
                ['instructor_role' => 'owner', 'revenue_share_percent' => 100,
                 'can_edit' => true, 'can_manage_students' => true, 'can_grade' => true,
                 'can_view_course_earnings' => true, 'status' => 'active', 'responded_at' => now()]
            );

            $lessonOrder = 0;
            foreach ($sections as $s => [$sectionEn, $sectionNe, $lessonTitles]) {
                $section = CourseSection::withTrashed()->updateOrCreate(
                    ['course_id' => $course->id, 'title_en' => $sectionEn],
                    ['title_ne' => $sectionNe, 'sort_order' => $s + 1, 'is_published' => true, 'deleted_at' => null]
                );
                foreach ($lessonTitles as $lessonTitle) {
                    $lessonOrder++;
                    $body = 'Demo lesson for testing only: '.$lessonTitle.'. '
                        .'This placeholder demo content shows how a real lesson will look — key points, examples and a short practice task.';
                    CourseLesson::withTrashed()->updateOrCreate(
                        ['course_id' => $course->id, 'title_en' => 'Demo: '.$lessonTitle],
                        ['course_section_id' => $section->id,
                         'title_ne' => 'डेमो पाठ: '.$lessonTitle,
                         'description_en' => 'Demo lesson (testing only).',
                         'lesson_type' => 'text',
                         'content_en' => $body, 'content_ne' => 'परीक्षणका लागि डेमो पाठ।',
                         'body_en' => $body, 'body_ne' => 'परीक्षणका लागि डेमो पाठ।',
                         'duration_minutes' => 15, 'sort_order' => $lessonOrder,
                         'is_free_preview' => $lessonOrder === 1,
                         'status' => 'published', 'deleted_at' => null]
                    );
                }
            }
        }

        foreach ([self::RICH_COURSE_SLUG, 'demo-gk-iq-foundation-course'] as $slug) {
            Enrollment::updateOrCreate(
                ['user_id' => $student->id, 'course_id' => $courses[$slug]->id],
                ['status' => 'active', 'enrolled_at' => now()]
            );
        }

        return $courses;
    }

    /**
     * 7 demo live classes: 1 live now, 4 upcoming, 2 recorded.
     * Times are relative to now and refreshed on every ensure run
     * (updateOrCreate by course + title). meeting_url uses the model's
     * encrypted cast; recording_url is a labeled demo placeholder.
     */
    private function ensureRichDemoLiveClasses(array $courses, array $instructors): void
    {
        // title_en, title_ne, course slug, host key, starts in minutes, duration minutes, status
        $defs = [
            [self::LIVE_NOW_TITLE, 'डेमो लाइभ: लोकसेवा सामान्य ज्ञान दोहोर्‍याइ', self::RICH_COURSE_SLUG, 'teacher', -30, 90, 'live'],
            ['Demo Live: Banking Numerical Ability', 'डेमो लाइभ: बैंकिङ सङ्ख्यात्मक क्षमता', 'demo-banking-assistant-course', 'teacher2', 180, 60, 'scheduled'],
            ['Demo Live: IQ Reasoning Tricks', 'डेमो लाइभ: IQ तर्क तरिका', 'demo-gk-iq-foundation-course', 'teacher3', 24 * 60, 60, 'scheduled'],
            ['Demo Live: CEE Biology Revision', 'डेमो लाइभ: CEE जीवविज्ञान दोहोर्‍याइ', 'demo-cee-entrance-course', 'teacher3', 2 * 24 * 60, 90, 'scheduled'],
            ['Demo Live: TSC Teaching Methods', 'डेमो लाइभ: शिक्षण विधि', 'demo-tsc-secondary-teaching-course', 'teacher', 3 * 24 * 60, 60, 'scheduled'],
            ['Demo Live: Police GK Practice (Recorded)', 'डेमो लाइभ: प्रहरी सामान्य ज्ञान अभ्यास (रेकर्ड)', 'demo-nepal-police-preparation-course', 'teacher3', -2 * 24 * 60, 60, 'completed'],
            ['Demo Live: English Grammar Basics (Recorded)', 'डेमो लाइभ: अङ्ग्रेजी व्याकरण आधार (रेकर्ड)', 'demo-tsc-secondary-teaching-course', 'teacher', -5 * 24 * 60, 60, 'completed'],
        ];
        foreach ($defs as [$titleEn, $titleNe, $courseSlug, $hostKey, $startsIn, $duration, $status]) {
            $startsAt = now()->addMinutes($startsIn);
            LiveClass::withTrashed()->updateOrCreate(
                ['course_id' => $courses[$courseSlug]->id, 'title_en' => $titleEn],
                ['host_user_id' => $instructors[$hostKey]->id,
                 'title_ne' => $titleNe,
                 'description_en' => 'Demo live class for testing only — not a real class.',
                 'description_ne' => 'परीक्षणका लागि मात्र डेमो लाइभ कक्षा।',
                 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes($duration),
                 'meeting_url' => 'https://example.com/demo-live',
                 'recording_url' => $status === 'completed' ? 'https://example.com/demo-recording' : null,
                 'status' => $status, 'deleted_at' => null]
            );
        }
    }

    /**
     * 12 extra bilingual demo questions (DEMO-Q4..Q15), 6 published
     * platform mock tests, 6 study materials, 5 notices, +2 blog,
     * +2 current affairs, +1 course package, +1 homepage banner.
     */
    private function ensureRichDemoTestsAndMore(User $teacher, User $reviewer, User $manager, array $instructors, array $categories, array $examinations, array $subjects, array $topics, array $courses): void
    {
        $gk = self::SUBJECT_SLUG;
        // code, subject slug, topic key, difficulty, en, ne, options [en, ne, correct]
        $questionDefs = [
            ['DEMO-Q4', $gk, $gk.'/demo-nepal-geography', 'easy',
                'Demo: What is the currency of Nepal?', 'डेमो: नेपालको मुद्रा कुन हो?',
                [['Nepalese rupee', 'नेपाली रुपैयाँ', true], ['Indian rupee', 'भारतीय रुपैयाँ', false], ['Taka', 'टाका', false], ['Yuan', 'युआन', false]]],
            ['DEMO-Q5', $gk, $gk.'/demo-nepal-history-culture', 'easy',
                'Demo: Lumbini is famous as the birthplace of whom?', 'डेमो: लुम्बिनी कसको जन्मस्थानका रूपमा प्रसिद्ध छ?',
                [['Gautama Buddha', 'गौतम बुद्ध', true], ['King Janak', 'राजा जनक', false], ['Araniko', 'अरनिको', false], ['Prithvi Narayan Shah', 'पृथ्वीनारायण शाह', false]]],
            ['DEMO-Q6', 'demo-english', 'demo-english/demo-english-vocabulary', 'easy',
                'Demo: Choose the synonym of "rapid".', 'डेमो: "rapid" को पर्यायवाची छान्नुहोस्।',
                [['Fast', 'छिटो', true], ['Slow', 'ढिलो', false], ['Weak', 'कमजोर', false], ['Late', 'अबेर', false]]],
            ['DEMO-Q7', 'demo-english', 'demo-english/demo-english-grammar', 'easy',
                'Demo: What is the past tense of "go"?', 'डेमो: "go" को भूतकाल के हो?',
                [['Went', 'गयो (went)', true], ['Goes', 'जान्छ (goes)', false], ['Going', 'जाँदै (going)', false], ['Gone to', 'गएको (gone to)', false]]],
            ['DEMO-Q8', 'demo-mathematics-iq', 'demo-mathematics-iq/demo-arithmetic', 'easy',
                'Demo: What is 15% of 200?', 'डेमो: २०० को १५% कति हुन्छ?',
                [['30', '३०', true], ['15', '१५', false], ['45', '४५', false], ['20', '२०', false]]],
            ['DEMO-Q9', 'demo-mathematics-iq', 'demo-mathematics-iq/demo-iq-reasoning', 'medium',
                'Demo: What comes next in the series 2, 4, 8, 16, ...?', 'डेमो: २, ४, ८, १६, ... शृङ्खलामा अर्को सङ्ख्या कुन हो?',
                [['32', '३२', true], ['24', '२४', false], ['20', '२०', false], ['18', '१८', false]]],
            ['DEMO-Q10', 'demo-mathematics-iq', 'demo-mathematics-iq/demo-arithmetic', 'easy',
                'Demo: If x + 7 = 15, what is x?', 'डेमो: x + ७ = १५ भए x कति हुन्छ?',
                [['8', '८', true], ['7', '७', false], ['22', '२२', false], ['9', '९', false]]],
            ['DEMO-Q11', 'demo-banking-awareness', 'demo-banking-awareness/demo-central-bank', 'easy',
                'Demo: Which institution is the central bank of Nepal?', 'डेमो: नेपालको केन्द्रीय बैंक कुन संस्था हो?',
                [['Nepal Rastra Bank', 'नेपाल राष्ट्र बैंक', true], ['Nepal Bank Limited', 'नेपाल बैंक लिमिटेड', false], ['Rastriya Banijya Bank', 'राष्ट्रिय वाणिज्य बैंक', false], ['Agricultural Development Bank', 'कृषि विकास बैंक', false]]],
            ['DEMO-Q12', 'demo-banking-awareness', 'demo-banking-awareness/demo-banking-services', 'easy',
                'Demo: What does ATM stand for?', 'डेमो: ATM को पूरा रूप के हो?',
                [['Automated Teller Machine', 'Automated Teller Machine', true], ['Automatic Transfer Money', 'Automatic Transfer Money', false], ['Any Time Money', 'Any Time Money', false], ['Account Transfer Machine', 'Account Transfer Machine', false]]],
            ['DEMO-Q13', 'demo-banking-awareness', 'demo-banking-awareness/demo-banking-services', 'medium',
                'Demo: In banking, what does KYC stand for?', 'डेमो: बैंकिङमा KYC को पूरा रूप के हो?',
                [['Know Your Customer', 'Know Your Customer', true], ['Keep Your Cash', 'Keep Your Cash', false], ['Know Your Credit', 'Know Your Credit', false], ['Key Yield Certificate', 'Key Yield Certificate', false]]],
            ['DEMO-Q14', 'demo-science', 'demo-science/demo-general-science', 'easy',
                'Demo: What is the chemical formula of water?', 'डेमो: पानीको रासायनिक सूत्र के हो?',
                [['H2O', 'H2O', true], ['CO2', 'CO2', false], ['O2', 'O2', false], ['NaCl', 'NaCl', false]]],
            ['DEMO-Q15', 'demo-science', 'demo-science/demo-general-science', 'easy',
                'Demo: Which planet is closest to the Sun?', 'डेमो: सूर्यको सबैभन्दा नजिकको ग्रह कुन हो?',
                [['Mercury', 'बुध', true], ['Venus', 'शुक्र', false], ['Earth', 'पृथ्वी', false], ['Mars', 'मङ्गल', false]]],
        ];
        $extra = $this->ensureQuestionPool($teacher, $reviewer, $manager, array_map(fn ($d) => [
            'code' => $d[0], 'subject' => $subjects[$d[1]], 'topic_id' => $topics[$d[2]]->id,
            'difficulty' => $d[3], 'en' => $d[4], 'ne' => $d[5], 'options' => $d[6],
        ], $questionDefs));

        // Full pool by code (Q1–Q3 from ensureContent + Q4–Q15 above).
        $pool = [];
        foreach (Question::whereIn('code', ['DEMO-Q1', 'DEMO-Q2', 'DEMO-Q3'])->get() as $q) {
            $pool[$q->code] = $q;
        }
        foreach ($extra as $q) {
            $pool[$q->code] = $q;
        }

        // --- 6 published platform tests (creator teacher, publisher manager) ---
        // slug, title_en, title_ne, type, access, price, category, examination, creator, minutes, previous-year, question codes
        $testDefs = [
            ['demo-daily-free-quiz', 'Demo Daily Free Quiz', 'डेमो दैनिक निःशुल्क क्विज', 'practice', 'free', null,
                'government-loksewa', 'demo-loksewa-kharidar', 'teacher3', 10, false,
                ['DEMO-Q4', 'DEMO-Q5', 'DEMO-Q6', 'DEMO-Q8', 'DEMO-Q9']],
            ['demo-loksewa-full-mock-test', 'Demo Loksewa Full Mock Test', 'डेमो लोकसेवा पूर्ण मक परीक्षा', 'mock', 'free', null,
                'government-loksewa', 'demo-loksewa-kharidar', 'teacher', 30, false,
                ['DEMO-Q1', 'DEMO-Q2', 'DEMO-Q3', 'DEMO-Q4', 'DEMO-Q5', 'DEMO-Q8', 'DEMO-Q9', 'DEMO-Q10']],
            ['demo-subject-wise-gk-test', 'Demo Subject-wise GK Test', 'डेमो विषयगत सामान्य ज्ञान परीक्षा', 'practice', 'free', null,
                'government-loksewa', 'demo-loksewa-kharidar', 'teacher3', 10, false,
                ['DEMO-Q1', 'DEMO-Q2', 'DEMO-Q3', 'DEMO-Q4', 'DEMO-Q5']],
            ['demo-previous-year-questions-test', 'Demo Previous-Year Questions Test', 'डेमो विगत वर्षका प्रश्न परीक्षा', 'mock', 'paid', 199,
                'government-loksewa', 'demo-loksewa-kharidar', 'teacher', 20, true,
                ['DEMO-Q1', 'DEMO-Q3', 'DEMO-Q5', 'DEMO-Q11', 'DEMO-Q14']],
            ['demo-banking-mock-test', 'Demo Banking Mock Test', 'डेमो बैंकिङ मक परीक्षा', 'mock', 'paid', 299,
                'banking-finance', 'demo-banking-assistant', 'teacher2', 20, false,
                ['DEMO-Q8', 'DEMO-Q9', 'DEMO-Q11', 'DEMO-Q12', 'DEMO-Q13']],
            ['demo-cee-mock-test', 'Demo CEE Mock Test', 'डेमो CEE मक परीक्षा', 'mock', 'free', null,
                'entrance-examinations', 'demo-cee-entrance', 'teacher3', 20, false,
                ['DEMO-Q6', 'DEMO-Q7', 'DEMO-Q8', 'DEMO-Q10', 'DEMO-Q14', 'DEMO-Q15']],
        ];
        $tests = [];
        foreach ($testDefs as [$slug, $titleEn, $titleNe, $type, $access, $price, $categorySlug, $examSlug, $creatorKey, $minutes, $previousYear, $codes]) {
            $test = ExamTest::withTrashed()->firstOrNew(['slug' => $slug]);
            $test->forceFill([
                'title_en' => $titleEn, 'title_ne' => $titleNe,
                'description_en' => 'Demo test for testing only.',
                'description_ne' => 'परीक्षणका लागि डेमो परीक्षा।',
                'instructions_en' => 'Answer all demo questions.',
                'instructions_ne' => 'सबै डेमो प्रश्नको उत्तर दिनुहोस्।',
                'examination_id' => $examinations[$examSlug]->id,
                'examination_category_id' => $categories[$categorySlug]->id,
                'created_by' => $instructors[$creatorKey]->id,
                'visibility' => 'platform', 'test_type' => $type,
                'is_previous_year' => $previousYear,
                'duration_minutes' => $minutes, 'passing_percentage' => 40,
                'negative_marking_mode' => 'none',
                'question_count_target' => count($codes), 'max_attempts' => null,
                'access_type' => $access, 'price' => $price, 'currency' => 'NPR',
                'result_visibility' => 'immediate', 'answer_key_release' => 'after_result',
                'language_mode' => 'bilingual', 'deleted_at' => null,
            ]);
            if (! $test->exists) {
                $test->status = 'draft';
                $test->current_version = 0;
            }
            $test->save();
            foreach ($codes as $i => $code) {
                TestQuestion::updateOrCreate(
                    ['exam_test_id' => $test->id, 'question_id' => $pool[$code]->id],
                    ['sort_order' => $i + 1, 'source' => 'manual']
                );
            }
            if ($test->status !== 'published' || ! $test->published_version_id) {
                app(TestBuilderService::class)->publish($test->fresh(), $manager);
            }
            $tests[$slug] = $test->fresh();
        }

        // --- Resource categories + 6 study materials ---
        $resourceCategories = [];
        foreach ([
            ['general-knowledge', 'General Knowledge', 'सामान्य ज्ञान'],
            ['iq-reasoning', 'IQ & Reasoning', 'IQ तथा तर्क'],
            ['current-affairs', 'Current Affairs', 'समसामयिक'],
            ['previous-year', 'Previous-Year', 'विगत वर्ष'],
        ] as $i => [$slug, $nameEn, $nameNe]) {
            $rcat = ResourceCategory::withTrashed()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $nameEn, 'name_ne' => $nameNe, 'sort_order' => $i + 1, 'is_active' => true]
            );
            if ($rcat->trashed()) {
                $rcat->restore();
            }
            $resourceCategories[$slug] = $rcat;
        }
        // slug, title_en, title_ne, resource category, access, price, subject, examination
        foreach ([
            ['demo-gk-notes', 'Demo GK Notes (Free PDF)', 'डेमो सामान्य ज्ञान नोट (निःशुल्क PDF)', 'general-knowledge', 'free', 0, $gk, 'demo-loksewa-kharidar'],
            ['demo-iq-practice-set', 'Demo IQ Practice Set (Premium PDF)', 'डेमो IQ अभ्यास सेट (प्रिमियम PDF)', 'iq-reasoning', 'paid', 199, 'demo-mathematics-iq', 'demo-loksewa-kharidar'],
            ['demo-current-affairs-digest', 'Demo Current Affairs Digest (Free PDF)', 'डेमो समसामयिक सारांश (निःशुल्क PDF)', 'current-affairs', 'free', 0, $gk, 'demo-loksewa-kharidar'],
            ['demo-previous-year-compilation', 'Demo Previous-Year Compilation (Premium PDF)', 'डेमो विगत वर्ष सङ्कलन (प्रिमियम PDF)', 'previous-year', 'paid', 299, $gk, 'demo-loksewa-kharidar'],
            ['demo-banking-awareness-notes', 'Demo Banking Awareness Notes (Free PDF)', 'डेमो बैंकिङ जानकारी नोट (निःशुल्क PDF)', 'general-knowledge', 'free', 0, 'demo-banking-awareness', 'demo-banking-assistant'],
            ['demo-english-grammar-guide', 'Demo English Grammar Guide (Premium PDF)', 'डेमो अङ्ग्रेजी व्याकरण गाइड (प्रिमियम PDF)', 'general-knowledge', 'paid', 149, 'demo-english', 'demo-tsc-secondary-teacher'],
        ] as $i => [$slug, $titleEn, $titleNe, $rcatSlug, $access, $price, $subjectSlug, $examSlug]) {
            $path = 'materials/'.$slug.'.pdf';
            self::ensureDemoPdf($path);
            StudyMaterial::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                ['title_en' => $titleEn, 'title_ne' => $titleNe,
                 'description_en' => 'Demo study material for testing only.',
                 'description_ne' => 'परीक्षणका लागि डेमो अध्ययन सामग्री।',
                 'material_type' => 'pdf', 'file_path' => $path,
                 'resource_category_id' => $resourceCategories[$rcatSlug]->id,
                 'subject_id' => $subjects[$subjectSlug]->id,
                 'examination_id' => $examinations[$examSlug]->id,
                 'examination_category_id' => $examinations[$examSlug]->examination_category_id,
                 'access' => $access, 'access_level' => $access, 'price' => $price,
                 'language' => 'bilingual', 'mime_type' => 'application/pdf', 'pages' => 1,
                 'file_size' => \Illuminate\Support\Facades\Storage::disk('private')->exists($path)
                     ? \Illuminate\Support\Facades\Storage::disk('private')->size($path) : null,
                 'status' => 'published', 'uploaded_by' => $teacher->id, 'reviewer_id' => $manager->id,
                 'publish_at' => now()->subDays($i), 'published_at' => now()->subDays($i), 'deleted_at' => null]
            );
        }

        // --- 5 notices (types per admin validation enum) ---
        foreach ([
            ['demo-vacancy-notice', 'vacancy', 'Demo vacancy notice: Kharidar (sample)', 'डेमो विज्ञापन सूचना: खरिदार (नमुना)', 'demo-loksewa-kharidar', 0],
            ['demo-exam-schedule-notice', 'notice', 'Demo exam schedule notice (sample)', 'डेमो परीक्षा तालिका सूचना (नमुना)', 'demo-banking-assistant', 1],
            ['demo-result-notice', 'result', 'Demo result notice (sample)', 'डेमो नतिजा सूचना (नमुना)', 'demo-tsc-secondary-teacher', 2],
            ['demo-admit-card-notice', 'admit_card', 'Demo admit card notice (sample)', 'डेमो प्रवेशपत्र सूचना (नमुना)', 'demo-cee-entrance', 3],
            ['demo-police-announcement-notice', 'announcement', 'Demo announcement: Police preparation (sample)', 'डेमो घोषणा: प्रहरी तयारी (नमुना)', 'demo-nepal-police-constable', 4],
        ] as [$slug, $type, $titleEn, $titleNe, $examSlug, $daysAgo]) {
            Notice::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                ['title_en' => $titleEn, 'title_ne' => $titleNe,
                 'body_en' => '<p>This is a demo notice for testing only — not an official notice. Always check the official source before acting.</p>',
                 'body_ne' => '<p>यो परीक्षणका लागि मात्र डेमो सूचना हो।</p>',
                 'type' => $type, 'audience' => 'all', 'is_pinned' => false, 'notify_on_publish' => false,
                 'examination_id' => $examinations[$examSlug]->id,
                 'examination_category_id' => $examinations[$examSlug]->examination_category_id,
                 'status' => 'published', 'author_id' => $manager->id, 'reviewer_id' => $manager->id,
                 'publish_at' => now()->subDays($daysAgo), 'published_at' => now()->subDays($daysAgo),
                 'deleted_at' => null]
            );
        }

        // --- +2 blog, +2 current affairs (staggered) ---
        $articleCat = ArticleCategory::withTrashed()->firstOrCreate(
            ['slug' => 'exam-preparation'],
            ['name_en' => 'Exam Preparation', 'name_ne' => 'परीक्षा तयारी', 'is_active' => true]
        );
        if ($articleCat->trashed()) {
            $articleCat->restore();
        }
        foreach ([
            ['demo-mock-test-strategy', 'blog', 'Demo: How to review a mock test', 'डेमो: मक परीक्षा कसरी समीक्षा गर्ने',
                'Demo article: turn every mock test into a revision list.', 2, null],
            ['demo-revision-techniques', 'blog', 'Demo: Revision techniques that stick', 'डेमो: याद रहने दोहोर्‍याइ तरिका',
                'Demo article: spaced repetition and active recall for exam preparation.', 4, null],
            ['demo-current-affairs-weekly', 'current_affairs', 'Demo: Weekly current affairs roundup', 'डेमो: साप्ताहिक समसामयिक सारांश',
                'Demo current-affairs entry for testing only — not real news.', 1, 1],
            ['demo-current-affairs-economy', 'current_affairs', 'Demo: Economy current affairs (sample)', 'डेमो: अर्थतन्त्र समसामयिक (नमुना)',
                'Demo current-affairs entry for testing only — not real news.', 2, 2],
        ] as [$slug, $type, $titleEn, $titleNe, $excerpt, $daysAgo, $affairsDaysAgo]) {
            Article::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                ['type' => $type, 'title_en' => $titleEn, 'title_ne' => $titleNe,
                 'article_category_id' => $articleCat->id,
                 'excerpt_en' => $excerpt,
                 'body_en' => '<p>This is demo content for testing only.</p><p>Replace with verified editorial content before launch.</p>',
                 'tags' => ['demo'], 'is_featured' => false, 'status' => 'published',
                 'author_id' => $teacher->id, 'reviewer_id' => $manager->id,
                 'affairs_date' => $affairsDaysAgo === null ? null : now()->subDays($affairsDaysAgo)->toDateString(),
                 'publish_at' => now()->subDays($daysAgo), 'published_at' => now()->subDays($daysAgo),
                 'deleted_at' => null]
            );
        }

        // --- +1 course package (course + test items) ---
        $package = ProductPackage::withTrashed()->updateOrCreate(
            ['slug' => 'demo-loksewa-success-package'],
            ['type' => 'course_package', 'title_en' => 'Demo Loksewa Success Package',
             'title_ne' => 'डेमो लोकसेवा सफलता प्याकेज',
             'description_en' => 'Demo package (testing only): Demo Loksewa Kharidar Complete Course + Demo Loksewa Full Mock Test.',
             'description_ne' => 'परीक्षणका लागि डेमो प्याकेज।',
             'price' => 3499, 'compare_price' => 4999, 'currency' => 'NPR',
             'validity_days' => 180, 'status' => 'published',
             'created_by' => $teacher->id, 'deleted_at' => null]
        );
        PackageItem::updateOrCreate(
            ['package_id' => $package->id, 'item_type' => 'course', 'item_id' => $courses[self::RICH_COURSE_SLUG]->id],
            ['sort_order' => 1]
        );
        PackageItem::updateOrCreate(
            ['package_id' => $package->id, 'item_type' => 'exam_test', 'item_id' => $tests['demo-loksewa-full-mock-test']->id],
            ['sort_order' => 2]
        );

        // --- +1 homepage banner (total 3) ---
        HomepageBanner::withTrashed()->updateOrCreate(
            ['title_en' => 'Demo: Live classes every day'],
            ['title_ne' => 'डेमो: हरेक दिन लाइभ कक्षा',
             'subtitle_en' => 'Demo banner — join live demo classes and watch recordings in your student portal.',
             'subtitle_ne' => 'परीक्षणका लागि डेमो ब्यानर।',
             'link_url' => '/courses', 'button_label_en' => 'Browse courses', 'button_label_ne' => 'कोर्स हेर्नुहोस्',
             'sort_order' => 3, 'is_active' => true, 'status' => 'published',
             'author_id' => $manager->id, 'deleted_at' => null]
        );
    }

    /** Phase 11: one submitted demo attempt with time data so analytics show real numbers. */
    private function ensureDemoAttempt(User $student, ExamTest $test): void
    {
        $exists = \App\Models\ExamAttempt::where('user_id', $student->id)
            ->where('exam_test_id', $test->id)->whereIn('status', ['submitted', 'auto_submitted'])->exists();
        if ($exists || $test->status !== 'published') {
            return;
        }
        $request = \Illuminate\Http\Request::create('/');
        $service = app(\App\Domain\Examination\AttemptService::class);
        $attempt = $service->start($student, $test, $request);
        foreach ($attempt->questions()->orderBy('sort_order')->get() as $i => $aq) {
            $correct = $aq->answer_key['correct_keys'] ?? [];
            $options = array_keys($aq->snapshot['options'] ?? []);
            // Answer first two correctly, rest incorrectly (demo analytics mix).
            $selected = $i < 2 ? array_values((array) $correct)
                : array_values(array_diff($options, (array) $correct));
            $selected = $selected ? [($selected[0] ?? null)] : [];
            $service->saveAnswer($attempt, $aq, ['selected' => array_filter($selected)], false,
                (int) $aq->client_revision, $request, 35 + $i * 20);
        }
        $service->submit($attempt->fresh(), 'demo-attempt-' . $attempt->id, $request);
    }

    /** Phase 10 demo content: banners, blog, current affairs, notice, resource. */
    private function ensurePhase10Content(User $teacher, User $manager): void
    {
        foreach ([
            ['Demo: Prepare with purpose','डेमो: उद्देश्यसहित तयारी गर्नुहोस्',
             'Demo banner — practice tests, courses and resources for examinations across Nepal.','/examinations','Explore examinations',1],
            ['Demo: New study resources','डेमो: नयाँ अध्ययन स्रोतहरू',
             'Demo banner — browse free notes and past papers in the resource library.','/resources','Browse resources',2],
        ] as [$en,$ne,$sub,$link,$btn,$sort]) {
            \App\Models\HomepageBanner::withTrashed()->updateOrCreate(
                ['title_en'=>$en],
                ['title_ne'=>$ne,'subtitle_en'=>$sub,'subtitle_ne'=>'परीक्षणका लागि डेमो ब्यानर।',
                 'link_url'=>$link,'button_label_en'=>$btn,'button_label_ne'=>'हेर्नुहोस्',
                 'sort_order'=>$sort,'is_active'=>true,'status'=>'published',
                 'author_id'=>$manager->id,'deleted_at'=>null]);
        }
        $cat = \App\Models\ArticleCategory::firstOrCreate(['slug'=>'exam-preparation'],
            ['name_en'=>'Exam Preparation','name_ne'=>'परीक्षा तयारी','is_active'=>true]);
        \App\Models\Article::withTrashed()->updateOrCreate(['slug'=>'demo-how-to-prepare'],
            ['type'=>'blog','title_en'=>'Demo: How to prepare for your examination',
             'title_ne'=>'डेमो: परीक्षाको तयारी कसरी गर्ने','article_category_id'=>$cat->id,
             'excerpt_en'=>'Demo article with a simple weekly study plan for testing the blog.',
             'body_en'=>'<p>This is demo content for testing only.</p><p>Make a weekly plan, practise past papers under timed conditions, and review your mistakes after every mock test.</p>',
             'tags'=>['demo','study-tips'],'is_featured'=>true,'status'=>'published',
             'author_id'=>$teacher->id,'reviewer_id'=>$manager->id,
             'publish_at'=>now()->subDay(),'published_at'=>now()->subDay(),'deleted_at'=>null]);
        \App\Models\Article::withTrashed()->updateOrCreate(['slug'=>'demo-current-affairs'],
            ['type'=>'current_affairs','title_en'=>'Demo: Current affairs roundup',
             'title_ne'=>'डेमो: समसामयिक सारांश','article_category_id'=>$cat->id,
             'excerpt_en'=>'Demo current-affairs entry for testing only — not real news.',
             'body_en'=>'<p>Demo current affairs for testing only. Replace with verified daily updates before launch.</p>',
             'tags'=>['demo'],'affairs_date'=>now()->toDateString(),'status'=>'published',
             'author_id'=>$teacher->id,'reviewer_id'=>$manager->id,
             'publish_at'=>now()->subDay(),'published_at'=>now()->subDay(),'deleted_at'=>null]);
        \App\Models\Notice::withTrashed()->updateOrCreate(['slug'=>'demo-welcome-notice'],
            ['title_en'=>'Demo notice: Welcome to ParikshyaMantra','title_ne'=>'डेमो सूचना: स्वागत छ',
             'body_en'=>'<p>This is a demo notice for testing only. Official notices will appear here.</p>',
             'type'=>'announcement','audience'=>'all','is_pinned'=>true,'notify_on_publish'=>false,
             'status'=>'published','author_id'=>$manager->id,'reviewer_id'=>$manager->id,
             'publish_at'=>now()->subDay(),'published_at'=>now()->subDay(),'deleted_at'=>null]);
        $rcat = \App\Models\ResourceCategory::firstOrCreate(['slug'=>'notes'],
            ['name_en'=>'Notes','name_ne'=>'नोटहरू','is_active'=>true]);
        $path = 'materials/demo-study-resource.pdf';
        self::ensureDemoPdf($path);
        \App\Models\StudyMaterial::withTrashed()->updateOrCreate(['slug'=>'demo-study-resource'],
            ['title_en'=>'Demo Study Resource (Free PDF)','title_ne'=>'डेमो अध्ययन स्रोत (निःशुल्क PDF)',
             'description_en'=>'Demo free PDF for testing the resource library and private download.',
             'description_ne'=>'परीक्षणका लागि डेमो PDF।','material_type'=>'pdf','file_path'=>$path,
             'resource_category_id'=>$rcat->id,'access'=>'free','access_level'=>'free','price'=>0,
             'language'=>'bilingual','mime_type'=>'application/pdf','pages'=>1,
             'file_size'=>\Illuminate\Support\Facades\Storage::disk('private')->exists($path)
                ? \Illuminate\Support\Facades\Storage::disk('private')->size($path) : null,
             'status'=>'published','uploaded_by'=>$teacher->id,'reviewer_id'=>$manager->id,
             'publish_at'=>now()->subDay(),'published_at'=>now()->subDay(),'deleted_at'=>null]);
    }

    /** Minimal valid 1-page PDF on the private disk (regenerated if missing,
     *  e.g. ephemeral Vercel storage). */
    public static function ensureDemoPdf(string $path): void
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('private');
        if ($disk->exists($path)) return;
        $text = 'ParikshyaMantra Demo Study Resource - demo content for testing only.';
        $stream = "BT /F1 14 Tf 56 760 Td (".str_replace(['(',')'],['\\(','\\)'],$text).") Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream).' >>'."\nstream\n".$stream."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n"; $offsets = [];
        foreach ($objects as $i=>$body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i+1)." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
        $pdf .= "trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
        $disk->put($path, $pdf);
    }

    /** @return list<Question> published demo questions (workflow via QuestionService) */
    private function ensureQuestions(User $teacher, User $reviewer, User $manager, Subject $subject): array
    {
        $defs = [
            ['code' => 'DEMO-Q1', 'en' => 'Demo: What is the capital city of Nepal?', 'ne' => 'डेमो: नेपालको राजधानी कुन हो?',
                'options' => [['Kathmandu', 'काठमाडौं', true], ['Pokhara', 'पोखरा', false], ['Biratnagar', 'विराटनगर', false], ['Lalitpur', 'ललितपुर', false]]],
            ['code' => 'DEMO-Q2', 'en' => 'Demo: Which is the highest mountain in the world?', 'ne' => 'डेमो: संसारको अग्लो हिमाल कुन हो?',
                'options' => [['Mount Everest', 'सगरमाथा', true], ['K2', 'के-टु', false], ['Annapurna', 'अन्नपूर्ण', false], ['Makalu', 'मकालु', false]]],
            ['code' => 'DEMO-Q3', 'en' => 'Demo: How many provinces are there in Nepal?', 'ne' => 'डेमो: नेपालमा कति प्रदेश छन्?',
                'options' => [['7', '७', true], ['5', '५', false], ['10', '१०', false], ['14', '१४', false]]],
        ];

        return $this->ensureQuestionPool($teacher, $reviewer, $manager,
            array_map(fn ($d) => $d + ['subject' => $subject], $defs));
    }

    /**
     * Idempotent demo question pool. Each def: code, en, ne, options
     * ([en, ne, is_correct] tuples), subject (Subject), optional
     * topic_id / difficulty. Workflow transitions run only when the
     * question is not already published (cold-start cost guard).
     *
     * @return list<Question>
     */
    private function ensureQuestionPool(User $teacher, User $reviewer, User $manager, array $defs): array
    {
        $service = app(QuestionService::class);
        $questions = [];
        foreach ($defs as $def) {
            $question = Question::withTrashed()->where('code', $def['code'])->first();
            if (! $question) {
                $question = $service->create($teacher, [
                    'code' => $def['code'],
                    'type' => 'single_choice',
                    'difficulty' => $def['difficulty'] ?? 'easy',
                    'marks' => 1,
                    'negative_marks' => 0,
                    'subject_id' => $def['subject']->id,
                    'topic_id' => $def['topic_id'] ?? null,
                    'visibility' => 'platform',
                    'language_mode' => 'bilingual',
                    'source_title' => 'Demo content',
                    'translations' => [
                        'en' => ['stem' => $def['en'], 'explanation' => 'Demo explanation.'],
                        'ne' => ['stem' => $def['ne'], 'explanation' => 'डेमो व्याख्या।'],
                    ],
                    'options' => array_map(fn ($o) => [
                        'is_correct' => $o[2],
                        'translations' => ['en' => $o[0], 'ne' => $o[1]],
                    ], $def['options']),
                    'tags' => ['demo'],
                ], 'Demo bootstrap');
            }
            if ($question->trashed()) {
                $question->restore();
            }
            // Drive the real workflow to published (idempotent by status).
            $question = $question->fresh();
            if (in_array($question->status, ['draft', 'correction_requested', 'rejected'], true)) {
                $question = $service->transition($teacher, $question, 'submit');
            }
            if (in_array($question->status, ['submitted', 'under_review'], true)) {
                $question = $service->transition($reviewer, $question, 'approve');
            }
            if ($question->status === 'approved') {
                $question = $service->transition($manager, $question, 'publish');
            }
            $questions[] = $question->fresh();
        }

        return $questions;
    }
}

