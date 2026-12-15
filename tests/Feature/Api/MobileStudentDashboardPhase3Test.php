<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Roles;
use App\Domain\Student\StudentAnalyticsService;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExaminationSchedule;
use App\Models\ExamOrganization;
use App\Models\ExamTest;
use App\Models\LessonProgress;
use App\Models\LiveClass;
use App\Models\Organization;
use App\Models\Question;
use App\Models\StudentExamGoal;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSpecialization;
use App\Models\TestVersion;
use App\Models\User;
use App\Services\MobileToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Mobile Phase 3: student dashboard aggregate + grouped search. */
class MobileStudentDashboardPhase3Test extends TestCase
{
    use RefreshDatabase;

    private function auth(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.app(MobileToken::class)->issue($user, 'test')];
    }

    private function category(string $slug, string $name): ExaminationCategory
    {
        return ExaminationCategory::create([
            'slug' => $slug, 'name_en' => $name, 'name_ne' => $name.' नेपाली',
            'is_active' => true, 'sort_order' => 1,
        ]);
    }

    private function publishedTest(User $creator, array $over = []): ExamTest
    {
        $test = ExamTest::create(array_merge([
            'slug' => 'test-'.uniqid(), 'title_en' => 'Mock Test', 'title_ne' => 'मक परीक्षा',
            'created_by' => $creator->id, 'visibility' => 'platform', 'status' => 'published',
            'test_type' => 'mock', 'duration_minutes' => 30, 'total_marks' => 10,
            'passing_marks' => 4, 'access_type' => 'free', 'published_at' => now(),
        ], $over));
        $version = TestVersion::create([
            'exam_test_id' => $test->id, 'version_number' => 1,
            'snapshot' => ['items' => []], 'content_hash' => hash('sha256', (string) $test->id),
            'created_by' => $creator->id,
        ]);
        $test->forceFill(['published_version_id' => $version->id, 'current_version' => 1])->save();

        return $test->fresh();
    }

    private function attempt(User $student, ExamTest $test, array $over = []): ExamAttempt
    {
        return ExamAttempt::create(array_merge([
            'exam_test_id' => $test->id, 'test_version_id' => $test->published_version_id,
            'user_id' => $student->id, 'attempt_number' => 1, 'status' => 'submitted',
            'started_at' => now()->subMinutes(20), 'expires_at' => now()->addMinutes(10),
            'submitted_at' => now()->subMinutes(10), 'total_marks' => 10, 'score' => 8,
            'percentage' => 80, 'passed' => true, 'correct_count' => 4,
            'incorrect_count' => 1, 'unattempted_count' => 0,
            'result_released_at' => now()->subMinutes(10),
        ], $over));
    }

    /** Demo-like seeded scenario shared by the dashboard tests. */
    private function scenario(): array
    {
        $student = $this->makeUser(Roles::STUDENT);
        $student->forceFill([
            'preferred_language' => 'ne',
            'onboarding_completed_at' => now(),
            'study_preferences' => ['preparation_level' => 'intermediate'],
        ])->save();
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);

        $loksewa = $this->category('government-loksewa', 'Government & Loksewa');
        $banking = $this->category('banking-finance', 'Banking & Finance');
        $psc = ExamOrganization::create([
            'slug' => 'psc', 'name_en' => 'Public Service Commission',
            'name_ne' => 'लोक सेवा आयोग', 'type' => 'government', 'is_active' => true,
        ]);
        $kharidar = Examination::create([
            'examination_category_id' => $loksewa->id, 'exam_organization_id' => $psc->id,
            'slug' => 'loksewa-kharidar', 'name_en' => 'Loksewa Kharidar',
            'name_ne' => 'लोकसेवा खरिदार', 'description_en' => 'Kharidar preparation',
            'is_active' => true, 'sort_order' => 1,
        ]);
        $bankExam = Examination::create([
            'examination_category_id' => $banking->id, 'slug' => 'banking-assistant',
            'name_en' => 'Banking Assistant', 'name_ne' => 'बैंकिङ सहायक',
            'is_active' => true, 'sort_order' => 1,
        ]);
        StudentExamGoal::create([
            'user_id' => $student->id, 'examination_category_id' => $loksewa->id,
            'is_primary' => true, 'target_date' => now()->addDays(30)->toDateString(),
        ]);

        $course = Course::create([
            'slug' => 'kharidar-course', 'title_en' => 'Kharidar Complete Course',
            'title_ne' => 'खरिदार कोर्स', 'teacher_id' => $teacher->id,
            'examination_category_id' => $loksewa->id, 'level' => 'beginner',
            'language_mode' => 'bilingual', 'access_type' => 'paid', 'price' => 1000,
            'status' => 'published', 'published_at' => now(),
        ]);
        $lesson1 = $course->lessons()->create([
            'title_en' => 'Syllabus Overview', 'title_ne' => 'पाठ्यक्रम', 'lesson_type' => 'text',
            'duration_minutes' => 10, 'status' => 'published', 'sort_order' => 1,
        ]);
        $course->lessons()->create([
            'title_en' => 'Geography Basics', 'title_ne' => 'भूगोल', 'lesson_type' => 'text',
            'duration_minutes' => 10, 'status' => 'published', 'sort_order' => 2,
        ]);
        Enrollment::create([
            'user_id' => $student->id, 'course_id' => $course->id, 'status' => 'active',
            'enrolled_at' => now()->subDays(2), 'progress_percent' => 0,
        ]);
        LessonProgress::create([
            'user_id' => $student->id, 'course_lesson_id' => $lesson1->id,
            'status' => 'completed', 'watched_seconds' => 600, 'completed_at' => now()->subDay(),
        ]);

        $daily = $this->publishedTest($teacher, [
            'slug' => 'daily-free-quiz', 'title_en' => 'Daily Free Quiz',
            'test_type' => 'practice', 'duration_minutes' => 10,
            'examination_category_id' => $loksewa->id, 'examination_id' => $kharidar->id,
        ]);
        $subject = Subject::create([
            'slug' => 'general-knowledge', 'name_en' => 'General Knowledge',
            'name_ne' => 'सामान्य ज्ञान', 'is_active' => true,
        ]);
        foreach (range(1, 2) as $i) {
            $q = Question::create([
                'uuid' => (string) Str::uuid(), 'type' => 'single_choice', 'status' => 'published',
                'difficulty' => 'easy', 'subject_id' => $subject->id, 'created_by' => $teacher->id,
                'visibility' => 'platform',
            ]);
            $daily->testQuestions()->create(['question_id' => $q->id, 'sort_order' => $i, 'source' => 'manual']);
        }
        // A submitted attempt in the goal category drives goal progress (80%).
        $this->attempt($student, $daily, ['submitted_at' => now()->subDay(), 'started_at' => now()->subDay()->subMinutes(10)]);

        StudyMaterial::create([
            'slug' => 'kharidar-notes', 'title_en' => 'Kharidar Notes', 'title_ne' => 'नोट',
            'status' => 'published', 'published_at' => now(), 'publish_at' => now()->subHour(),
            'examination_id' => $kharidar->id, 'examination_category_id' => $loksewa->id,
            'access_level' => 'free', 'access' => 'free',
        ]);

        $articleCategory = ArticleCategory::create([
            'slug' => 'current-affairs-cat', 'name_en' => 'Current Affairs', 'name_ne' => 'समसामयिक',
            'is_active' => true,
        ]);
        Article::create([
            'type' => 'current_affairs', 'slug' => 'weekly-affairs',
            'title_en' => 'Weekly Current Affairs', 'title_ne' => 'साप्ताहिक समसामयिक',
            'excerpt_en' => 'This week in Nepal.', 'body_en' => '<p>Body</p>',
            'article_category_id' => $articleCategory->id, 'status' => 'published',
            'publish_at' => now()->subHour(), 'published_at' => now()->subHour(),
        ]);

        return compact('student', 'teacher', 'loksewa', 'banking', 'kharidar', 'bankExam', 'course', 'daily', 'subject');
    }

    public function test_student_dashboard_shape_and_real_data(): void
    {
        $s = $this->scenario();

        $response = $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/student/dashboard')->assertOk();

        $response->assertJsonStructure(['data' => [
            'student' => ['name', 'avatar_url', 'goal_label', 'preparation_level', 'preferred_language', 'onboarding_completed'],
            'preparation' => ['goals' => [['id', 'name', 'name_ne', 'slug', 'progress_percent', 'upcoming_exam']], 'next_action' => ['type', 'label', 'label_ne', 'target_slug']],
            'quick_stats' => ['tests_attempted', 'average_score_percent', 'accuracy_percent', 'study_streak_days', 'learning_time_minutes'],
            'recommended_examinations' => [['id', 'slug', 'title', 'category' => ['id', 'name', 'name_ne'], 'organization', 'description', 'resources_count']],
            'enrolled_courses' => [['slug', 'title', 'teacher_name', 'progress_percent', 'last_lesson_title', 'thumbnail_url']],
            'daily_quiz' => ['available', 'completed_today', 'test' => ['slug', 'title', 'question_count', 'duration_minutes', 'difficulty', 'is_free']],
            'current_affairs' => [['slug', 'title', 'category', 'published_at', 'excerpt']],
            'upcoming_activities', 'notifications' => ['unread_count'],
            'popular_searches', 'section_errors',
        ]])
            ->assertJsonPath('data.student.goal_label', 'Government & Loksewa')
            ->assertJsonPath('data.student.preparation_level', 'intermediate')
            ->assertJsonPath('data.student.preferred_language', 'ne')
            ->assertJsonPath('data.student.onboarding_completed', true)
            ->assertJsonPath('data.preparation.goals.0.slug', 'government-loksewa')
            ->assertJsonPath('data.preparation.goals.0.progress_percent', 80)
            ->assertJsonPath('data.preparation.goals.0.upcoming_exam.slug', 'government-loksewa')
            ->assertJsonPath('data.preparation.next_action.type', 'daily_quiz')
            ->assertJsonPath('data.preparation.next_action.target_slug', 'daily-free-quiz')
            ->assertJsonPath('data.quick_stats.tests_attempted', 1)
            ->assertJsonPath('data.quick_stats.average_score_percent', 80)
            ->assertJsonPath('data.quick_stats.learning_time_minutes', 10)
            ->assertJsonPath('data.enrolled_courses.0.slug', 'kharidar-course')
            ->assertJsonPath('data.enrolled_courses.0.progress_percent', 50)
            ->assertJsonPath('data.enrolled_courses.0.last_lesson_title', 'Syllabus Overview')
            ->assertJsonPath('data.daily_quiz.available', true)
            ->assertJsonPath('data.daily_quiz.completed_today', false)
            ->assertJsonPath('data.daily_quiz.test.question_count', 2)
            ->assertJsonPath('data.daily_quiz.test.difficulty', 'easy')
            ->assertJsonPath('data.daily_quiz.test.is_free', true)
            ->assertJsonPath('data.current_affairs.0.slug', 'weekly-affairs')
            ->assertJsonPath('data.current_affairs.0.category', 'Current Affairs')
            ->assertJsonPath('data.notifications.unread_count', 0);

        // Recommended by goal: only the goal-category examination, with
        // resources_count = 1 material + 1 test linked to it.
        $recommended = $response->json('data.recommended_examinations');
        $this->assertCount(1, $recommended);
        $this->assertSame('loksewa-kharidar', $recommended[0]['slug']);
        $this->assertSame('Public Service Commission', $recommended[0]['organization']);
        $this->assertSame(2, $recommended[0]['resources_count']);

        $this->assertContains('Government & Loksewa', $response->json('data.popular_searches'));
        $this->assertSame([], $response->json('data.section_errors'));
        // No answer material anywhere in the payload.
        $this->assertStringNotContainsString('is_correct', $response->getContent());
        $this->assertStringNotContainsString('answer_key', $response->getContent());
    }

    public function test_daily_quiz_completion_flips_and_next_action_moves_to_course(): void
    {
        $s = $this->scenario();
        $this->attempt($s['student'], $s['daily'], ['attempt_number' => 2]);

        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/student/dashboard')->assertOk()
            ->assertJsonPath('data.daily_quiz.completed_today', true)
            ->assertJsonPath('data.preparation.next_action.type', 'continue_course')
            ->assertJsonPath('data.preparation.next_action.target_slug', 'kharidar-course');
    }

    public function test_upcoming_activities_only_future_and_sorted(): void
    {
        $s = $this->scenario();
        $student = $s['student'];

        LiveClass::create([
            'course_id' => $s['course']->id, 'host_user_id' => $s['teacher']->id,
            'title_en' => 'Past Live Class', 'title_ne' => 'विगत', 'status' => 'scheduled',
            'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'meeting_url' => 'https://meet.example.com/past',
        ]);
        LiveClass::create([
            'course_id' => $s['course']->id, 'host_user_id' => $s['teacher']->id,
            'title_en' => 'Future Live Class', 'title_ne' => 'आगामी', 'status' => 'scheduled',
            'starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(6), 'meeting_url' => 'https://meet.example.com/future',
        ]);
        $this->publishedTest($s['teacher'], [
            'slug' => 'future-mock', 'title_en' => 'Future Mock',
            'starts_at' => now()->addHours(2), 'ends_at' => now()->addHours(4),
        ]);
        $this->publishedTest($s['teacher'], [
            'slug' => 'past-mock', 'title_en' => 'Past Mock',
            'starts_at' => now()->subHours(3), 'ends_at' => now()->subHour(),
        ]);

        $org = Organization::create([
            'owner_user_id' => $s['teacher']->id, 'name' => 'Demo Institute',
            'slug' => 'demo-institute', 'type' => 'institution', 'status' => 'active',
        ]);
        $org->members()->attach($student->id, ['membership_role' => 'student', 'status' => 'active']);
        ExaminationSchedule::create([
            'organization_id' => $org->id, 'title' => 'Institute Mock Schedule',
            'starts_at' => now()->addHours(3), 'ends_at' => now()->addHours(5),
            'status' => 'scheduled', 'created_by' => $s['teacher']->id,
        ]);
        ExaminationSchedule::create([
            'organization_id' => $org->id, 'title' => 'Past Schedule',
            'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHours(2),
            'status' => 'scheduled', 'created_by' => $s['teacher']->id,
        ]);

        $activities = $this->withHeaders($this->auth($student))
            ->getJson('/api/v1/student/dashboard')->assertOk()
            ->json('data.upcoming_activities');

        $this->assertSame(['mock_test', 'schedule', 'live_class'],
            array_column($activities, 'type'));
        $this->assertSame('future-mock', $activities[0]['target_slug']);
        foreach ($activities as $activity) {
            $this->assertTrue(now()->lt($activity['starts_at']));
        }
    }

    public function test_dashboard_unauthenticated_401_and_empty_state(): void
    {
        $this->getJson('/api/v1/student/dashboard')->assertStatus(401);
        $this->getJson('/api/v1/search?q=loksewa')->assertStatus(401);

        $student = $this->makeUser(Roles::STUDENT);
        $this->withHeaders($this->auth($student))
            ->getJson('/api/v1/student/dashboard')->assertOk()
            ->assertJsonPath('data.preparation.goals', [])
            ->assertJsonPath('data.preparation.next_action', null)
            ->assertJsonPath('data.daily_quiz.available', false)
            ->assertJsonPath('data.daily_quiz.test', null)
            ->assertJsonPath('data.quick_stats.tests_attempted', 0)
            ->assertJsonPath('data.quick_stats.average_score_percent', null)
            ->assertJsonPath('data.recommended_examinations', [])
            ->assertJsonPath('data.enrolled_courses', []);
    }

    public function test_section_failure_is_isolated(): void
    {
        $s = $this->scenario();
        $this->app->instance(StudentAnalyticsService::class,
            new class extends StudentAnalyticsService
            {
                public function summary(User $user): array
                {
                    throw new \RuntimeException('boom');
                }
            });

        $response = $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/student/dashboard')->assertOk();

        $response->assertJsonPath('data.quick_stats.tests_attempted', 0)
            ->assertJsonPath('data.daily_quiz.available', true)
            ->assertJsonPath('data.enrolled_courses.0.slug', 'kharidar-course');
        $this->assertArrayHasKey('quick_stats', $response->json('data.section_errors'));
        $this->assertStringNotContainsString('boom', $response->getContent());
    }

    public function test_search_groups_teachers_subjects_categories_and_backward_compat(): void
    {
        $s = $this->scenario();
        $student = $s['student'];

        // Public + verified teacher with a subject specialization.
        $profile = TeacherProfile::create([
            'user_id' => $s['teacher']->id, 'teacher_type' => 'internal', 'type' => 'internal',
            'slug' => 'gk-teacher', 'headline_en' => 'General Knowledge instructor',
            'subjects' => 'General Knowledge', 'is_public' => true,
            'is_verified' => true, 'verification_status' => 'verified',
        ]);
        TeacherSpecialization::create([
            'teacher_profile_id' => $profile->id, 'subject_id' => $s['subject']->id,
            'examination_category_id' => $s['loksewa']->id,
        ]);
        // Private/unverified teacher must never appear.
        $hidden = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $hidden->forceFill(['name' => 'Hidden Knowledge Teacher'])->save();
        TeacherProfile::create([
            'user_id' => $hidden->id, 'teacher_type' => 'external', 'type' => 'external',
            'slug' => 'hidden-teacher', 'headline_en' => 'General Knowledge hidden',
            'subjects' => 'General Knowledge', 'is_public' => false,
            'is_verified' => false, 'verification_status' => 'pending',
        ]);

        $headers = $this->auth($student);
        $response = $this->withHeaders($headers)
            ->getJson('/api/v1/search?q='.urlencode('General Knowledge'))->assertOk();

        $response->assertJsonStructure(['data' => [
            'categories', 'examinations', 'courses', 'subjects', 'teachers',
            'materials', 'tests', 'articles', 'notices',
        ]]);
        $teachers = $response->json('data.teachers');
        $this->assertCount(1, $teachers);
        $this->assertSame('gk-teacher', $teachers[0]['slug']);
        $this->assertSame('General Knowledge', $teachers[0]['subject']);
        $this->assertArrayNotHasKey('email', $teachers[0]);
        $this->assertArrayNotHasKey('phone', $teachers[0]);
        $this->assertSame('general-knowledge', $response->json('data.subjects.0.slug'));

        $loksewa = $this->withHeaders($headers)
            ->getJson('/api/v1/search?q=Loksewa')->assertOk();
        $this->assertSame('government-loksewa', $loksewa->json('data.categories.0.slug'));
        $this->assertSame('loksewa-kharidar', $loksewa->json('data.examinations.0.slug'));
        // Backward-compatible groups still populated with old shapes.
        $kharidar = $this->withHeaders($headers)
            ->getJson('/api/v1/search?q=Kharidar')->assertOk();
        $this->assertSame('kharidar-course', $kharidar->json('data.courses.0.slug'));
        $this->assertNotEmpty($kharidar->json('data.materials'));
        $this->assertSame('weekly-affairs',
            $this->withHeaders($headers)->getJson('/api/v1/search?q=Weekly')
                ->assertOk()->json('data.articles.0.slug'));

        // Empty query: every group present and empty.
        $empty = $this->withHeaders($headers)->getJson('/api/v1/search')->assertOk()
            ->json('data');
        $this->assertSame(
            ['categories', 'examinations', 'courses', 'subjects', 'teachers',
                'materials', 'tests', 'articles', 'notices'],
            array_keys($empty));
        foreach ($empty as $group) {
            $this->assertSame([], $group);
        }
    }
}
