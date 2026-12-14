<?php

namespace App\Domain\Identity;

use App\Domain\Examination\TestBuilderService;
use App\Domain\QuestionBank\QuestionService;
use App\Models\Course;
use App\Models\CourseInstructor;
use App\Models\CourseLesson;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TestQuestion;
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
        $marker = sys_get_temp_dir().'/pm-demo-p8-'.hash('sha256', $password.'|'.config('database.default').'|'.(string) config('database.connections.'.config('database.default').'.database'));

        if (! $force) {
            if (self::$doneThisProcess) {
                return true;
            }
            if (is_file($marker)
                && User::where('email', 'student@demo.parikshyamantra.local')->exists()
                && ExamTest::where('slug', self::TEST_SLUG)->where('status', 'published')->exists()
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
    }

    /** @return list<Question> published demo questions (workflow via QuestionService) */
    private function ensureQuestions(User $teacher, User $reviewer, User $manager, Subject $subject): array
    {
        $service = app(QuestionService::class);
        $defs = [
            ['code' => 'DEMO-Q1', 'en' => 'Demo: What is the capital city of Nepal?', 'ne' => 'डेमो: नेपालको राजधानी कुन हो?',
                'options' => [['Kathmandu', 'काठमाडौं', true], ['Pokhara', 'पोखरा', false], ['Biratnagar', 'विराटनगर', false], ['Lalitpur', 'ललितपुर', false]]],
            ['code' => 'DEMO-Q2', 'en' => 'Demo: Which is the highest mountain in the world?', 'ne' => 'डेमो: संसारको अग्लो हिमाल कुन हो?',
                'options' => [['Mount Everest', 'सगरमाथा', true], ['K2', 'के-टु', false], ['Annapurna', 'अन्नपूर्ण', false], ['Makalu', 'मकालु', false]]],
            ['code' => 'DEMO-Q3', 'en' => 'Demo: How many provinces are there in Nepal?', 'ne' => 'डेमो: नेपालमा कति प्रदेश छन्?',
                'options' => [['7', '७', true], ['5', '५', false], ['10', '१०', false], ['14', '१४', false]]],
        ];

        $questions = [];
        foreach ($defs as $def) {
            $question = Question::withTrashed()->where('code', $def['code'])->first();
            if (! $question) {
                $question = $service->create($teacher, [
                    'code' => $def['code'],
                    'type' => 'single_choice',
                    'difficulty' => 'easy',
                    'marks' => 1,
                    'negative_marks' => 0,
                    'subject_id' => $subject->id,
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
