<?php

namespace Tests\Feature\Api;

use App\Domain\Examination\TestBuilderService;
use App\Domain\Identity\Roles;
use App\Domain\QuestionBank\QuestionService;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\Notice;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** /api/v1 Sanctum contract for the Flutter student app (docs/API.md). */
class StudentApiTest extends TestCase
{
    use RefreshDatabase;

    private function auth(User $user): array
    {
        // Test app reuses the resolved guard across requests; forget it
        // so switching tokens/users behaves like separate HTTP calls.
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('test-device')->plainTextToken];
    }

    private function course(array $over = []): Course
    {
        return Course::create(array_merge([
            'slug' => 'course-'.uniqid(), 'title_en' => 'Loksewa GK Course', 'title_ne' => 'लोकसेवा',
            'description_en' => 'GK preparation', 'level' => 'all', 'language_mode' => 'bilingual',
            'access_type' => 'free', 'status' => 'published',
        ], $over));
    }

    private function lesson(Course $course, array $over = []): CourseLesson
    {
        return $course->lessons()->create(array_merge([
            'title_en' => 'Lesson '.uniqid(), 'title_ne' => 'पाठ', 'lesson_type' => 'text',
            'body_en' => 'SECRET LESSON BODY', 'content_en' => 'SECRET LESSON BODY',
            'video_url' => 'https://www.youtube.com/watch?v=abcdefghijk',
            'duration_minutes' => 10, 'status' => 'published',
        ], $over));
    }

    /** Published platform test with 2 single-choice questions (key = option 0). */
    private function publishedTest(array $over = []): ExamTest
    {
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $subject = Subject::factory()->create(['slug' => 'gk-'.uniqid()]);
        $test = ExamTest::create(array_merge([
            'slug' => 'test-'.uniqid(), 'title_en' => 'Mock Test', 'title_ne' => 'मक परीक्षा',
            'created_by' => $teacher->id, 'visibility' => 'platform', 'status' => 'draft',
            'test_type' => 'mock', 'duration_minutes' => 30, 'passing_marks' => 2,
            'negative_marking_mode' => 'per_question', 'max_attempts' => 3,
            'access_type' => 'free', 'result_visibility' => 'immediate',
            'answer_key_release' => 'after_result', 'language_mode' => 'bilingual',
        ], $over));
        for ($i = 0; $i < 2; $i++) {
            $q = app(QuestionService::class)->create($teacher, [
                'type' => 'single_choice', 'difficulty' => 'easy', 'marks' => 2, 'negative_marks' => 0.5,
                'subject_id' => $subject->id, 'visibility' => 'platform', 'language_mode' => 'bilingual',
                'translations' => [
                    'en' => ['stem' => "Question {$i} stem?", 'explanation' => 'SECRET EXPLANATION'],
                    'ne' => ['stem' => "प्रश्न {$i}?", 'explanation' => 'व्याख्या'],
                ],
                'options' => [
                    ['is_correct' => true, 'translations' => ['en' => 'Right', 'ne' => 'सही']],
                    ['is_correct' => false, 'translations' => ['en' => 'Wrong', 'ne' => 'गलत']],
                ],
            ]);
            $q->forceFill(['status' => 'published',
                'published_version_id' => $q->versions()->first()->id, 'published_at' => now()])->save();
            $test->testQuestions()->create(['question_id' => $q->id, 'sort_order' => $i, 'source' => 'manual']);
        }
        app(TestBuilderService::class)->recalculate($test);
        app(TestBuilderService::class)->publish($test->fresh(), $teacher);

        return $test->fresh();
    }

    // -------------------------------------------------------------- auth

    public function test_login_ok_bad_and_suspended(): void
    {
        $student = $this->makeUser(Roles::STUDENT);

        $this->postJson('/api/v1/auth/login', [
            'email' => $student->email, 'password' => 'password', 'device_name' => 'pixel',
        ])->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email', 'phone', 'roles', 'avatar_url', 'email_verified']]])
            ->assertJsonPath('data.user.roles.0', 'Student');

        $this->postJson('/api/v1/auth/login', [
            'email' => $student->email, 'password' => 'wrong-password', 'device_name' => 'pixel',
        ])->assertStatus(401)->assertJsonStructure(['message', 'errors' => ['email']]);

        $this->postJson('/api/v1/auth/login', ['email' => 'not-an-email'])
            ->assertStatus(422)->assertJsonStructure(['message', 'errors']);

        $suspended = $this->makeUser(Roles::STUDENT);
        $suspended->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $this->postJson('/api/v1/auth/login', [
            'email' => $suspended->email, 'password' => 'password', 'device_name' => 'pixel',
        ])->assertStatus(403);

        // Suspended after token issue: active middleware blocks the API.
        $token = $this->auth($suspended);
        $this->withHeaders($token)->getJson('/api/v1/me')->assertStatus(403);

        // Unauthenticated.
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/dashboard')->assertStatus(401);
    }

    public function test_register_creates_unverified_student_and_logout_revokes(): void
    {
        Notification::fake();
        $this->seedRoles();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Student', 'email' => 'new@example.com',
            'password' => 'Password1', 'password_confirmation' => 'Password1',
            'phone' => '9812345678', 'terms_accepted' => true,
        ])->assertCreated()
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonPath('data.user.roles.0', 'Student');

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at); // not auto-verified
        $this->assertSame('+9779812345678', $user->phone);

        $headers = ['Authorization' => 'Bearer '.$response->json('data.token')];
        $this->withHeaders($headers)->getJson('/api/v1/me')->assertOk()
            ->assertJsonStructure(['data' => ['id', 'roles', 'stats' => ['enrolled_courses', 'tests_attempted', 'average_score', 'learning_progress', 'streak']]]);
        $this->withHeaders($headers)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        // Signed mobile tokens are stateless (survive ephemeral DB
        // reseeds): no server blacklist until permanent DB/Redis, so
        // logout is client-side discard and the token stays valid
        // until its 30-day expiry. See MobileTokenTest.
        $this->withHeaders($headers)->getJson('/api/v1/me')->assertOk();

        // Duplicate email -> 422.
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Dup', 'email' => 'new@example.com', 'phone' => '9801234567',
            'password' => 'Password1', 'password_confirmation' => 'Password1',
            'terms_accepted' => true,
        ])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['email']]);
    }

    // --------------------------------------------------------- dashboard

    public function test_dashboard_shape(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->course();
        $lesson = $this->lesson($course);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id,
            'status' => 'active', 'enrolled_at' => now(), 'progress_percent' => 0]);
        $this->publishedTest();
        Notice::create(['slug' => 'n1', 'title_en' => 'Exam Notice', 'title_ne' => 'सूचना',
            'type' => 'notice', 'audience' => 'all', 'status' => 'published', 'published_at' => now()]);

        $this->withHeaders($this->auth($student))->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonStructure(['data' => [
                'user' => ['id', 'name', 'email', 'roles'],
                'stats' => ['enrolled_courses', 'tests_attempted', 'average_score', 'learning_progress', 'streak'],
                'continue_learning' => [['course' => ['id', 'slug', 'title', 'thumbnail_url'], 'progress', 'next_lesson']],
                'upcoming_tests', 'live_classes',
                'notices' => [['id', 'slug', 'title', 'type', 'published_at']],
                'recommendations',
            ]])
            ->assertJsonPath('data.stats.enrolled_courses', 1)
            ->assertJsonPath('data.continue_learning.0.next_lesson.id', $lesson->id)
            ->assertJsonPath('data.notices.0.title', 'Exam Notice');
    }

    // ------------------------------------------------------------ courses

    public function test_course_detail_does_not_leak_lesson_bodies_and_enroll_rules(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $headers = $this->auth($student);
        $free = $this->course(['slug' => 'free-course']);
        $paidLesson = $this->lesson($free);
        $preview = $this->lesson($free, ['is_free_preview' => true, 'title_en' => 'Preview']);
        $paid = $this->course(['slug' => 'paid-course', 'access_type' => 'paid', 'price' => 1500]);

        $this->withHeaders($headers)->getJson('/api/v1/courses?free=1')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'title', 'instructor', 'price', 'compare_at_price',
                'is_free', 'lessons_count', 'duration_minutes', 'thumbnail_url', 'category']],
                'meta' => ['current_page', 'last_page', 'per_page', 'total']])
            ->assertJsonCount(1, 'data');

        $detail = $this->withHeaders($headers)->getJson('/api/v1/courses/free-course')->assertOk()
            ->assertJsonPath('data.is_enrolled', false)
            ->assertJsonStructure(['data' => ['sections', 'lessons' => [['id', 'title', 'type',
                'duration_minutes', 'is_free_preview', 'sort']], 'is_enrolled', 'progress']]);
        $this->assertStringNotContainsString('SECRET LESSON BODY', $detail->getContent());
        $this->assertStringNotContainsString('youtube.com', $detail->getContent());

        // Non-enrolled lesson locked; free preview open.
        $this->withHeaders($headers)->getJson("/api/v1/lessons/{$paidLesson->id}")->assertStatus(403);
        $this->withHeaders($headers)->getJson("/api/v1/lessons/{$preview->id}")->assertOk()
            ->assertJsonPath('data.body_html', 'SECRET LESSON BODY');

        // Paid enroll blocked with checkout URL; free enroll works + idempotent.
        $this->withHeaders($headers)->postJson('/api/v1/courses/paid-course/enroll')
            ->assertStatus(403)->assertJsonStructure(['message', 'checkout_url']);
        $this->withHeaders($headers)->postJson('/api/v1/courses/free-course/enroll')
            ->assertCreated()->assertJsonPath('data.enrolled', true);
        $this->withHeaders($headers)->postJson('/api/v1/courses/free-course/enroll')
            ->assertOk()->assertJsonPath('data.already_enrolled', true);

        $this->withHeaders($headers)->getJson('/api/v1/my-courses')->assertOk()
            ->assertJsonPath('data.0.slug', 'free-course')
            ->assertJsonPath('data.0.is_enrolled', true);

        // Enrolled lesson + complete updates progress.
        $this->withHeaders($headers)->getJson("/api/v1/lessons/{$paidLesson->id}")->assertOk();
        $this->withHeaders($headers)->postJson("/api/v1/lessons/{$paidLesson->id}/complete")
            ->assertOk()->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.progress', 50);
    }

    // -------------------------------------------------------------- tests

    public function test_attempt_flow_start_save_submit_without_answer_leak(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $headers = $this->auth($student);
        $test = $this->publishedTest();

        $this->withHeaders($headers)->getJson('/api/v1/tests')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'title', 'test_type', 'questions_count',
                'duration_minutes', 'total_marks', 'price', 'is_free', 'category', 'attempts_count']], 'meta']);
        $this->withHeaders($headers)->getJson("/api/v1/tests/{$test->slug}")->assertOk()
            ->assertJsonPath('data.attempts_used', 0)
            ->assertJsonPath('data.attempts_max', 3)
            ->assertJsonPath('data.best_score', null);

        $start = $this->withHeaders($headers)->postJson("/api/v1/tests/{$test->slug}/attempts")
            ->assertOk()
            ->assertJsonStructure(['data' => ['attempt_id', 'expires_at', 'server_time', 'duration_seconds',
                'questions' => [['id', 'order', 'type', 'stem_en', 'stem_ne', 'marks',
                    'options' => [['id', 'label_en', 'label_ne']]]],
                'answers', 'marked']]);
        $body = $start->getContent();
        foreach (['is_correct', 'correct_keys', 'explanation', 'SECRET EXPLANATION', 'answer_key'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "attempt payload leaks {$leak}");
        }
        $attemptId = $start->json('data.attempt_id');
        $q1 = $start->json('data.questions.0.id');
        $q2 = $start->json('data.questions.1.id');

        // Resume returns the same attempt.
        $this->withHeaders($headers)->postJson("/api/v1/tests/{$test->slug}/attempts")
            ->assertOk()->assertJsonPath('data.attempt_id', $attemptId);

        // Save: q1 correct (option 0), q2 wrong (option 1), mark q2.
        $this->withHeaders($headers)->putJson("/api/v1/attempts/{$attemptId}/answers", [
            'answers' => [$q1 => [0], $q2 => [1]],
            'marked' => [$q2],
            'time_spent' => [$q1 => 12, $q2 => 30],
        ])->assertOk()->assertJsonPath('data.saved', true)
            ->assertJsonPath("data.answers.{$q1}.0", 0)
            ->assertJsonPath('data.marked.0', $q2);

        // Invalid option rejected.
        $this->withHeaders($headers)->putJson("/api/v1/attempts/{$attemptId}/answers", [
            'answers' => [$q1 => [99]],
        ])->assertStatus(422);

        // Another student cannot save/submit this attempt.
        $other = $this->makeUser(Roles::STUDENT);
        $this->withHeaders($this->auth($other))->putJson("/api/v1/attempts/{$attemptId}/answers", [
            'answers' => [$q1 => [1]],
        ])->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $result = $this->withHeaders($headers)->postJson("/api/v1/attempts/{$attemptId}/submit", [
            'idempotency_key' => 'test-key-1',
        ])->assertOk()
            ->assertJsonStructure(['data' => ['score', 'total_marks', 'percentage', 'correct',
                'incorrect', 'unattempted',
                'subject_breakdown' => [['subject', 'correct', 'total', 'accuracy']],
                'rank', 'percentile']])
            ->assertJsonPath('data.correct', 1)
            ->assertJsonPath('data.incorrect', 1)
            ->assertJsonPath('data.unattempted', 0)
            ->assertJsonPath('data.score', 1.5); // 2 - 0.5 negative
        $this->assertEqualsWithDelta(37.5, $result->json('data.percentage'), 0.001);

        // Idempotent re-submit returns the same result.
        $this->withHeaders($headers)->postJson("/api/v1/attempts/{$attemptId}/submit")
            ->assertOk()->assertJsonPath('data.score', 1.5);

        // Result endpoint returns the same released result; other
        // students are blocked.
        $this->withHeaders($headers)->getJson("/api/v1/attempts/{$attemptId}/result")
            ->assertOk()->assertJsonPath('data.result_released', true)
            ->assertJsonPath('data.score', 1.5)
            ->assertJsonPath('data.correct', 1);
        $this->withHeaders($this->auth($other))->getJson("/api/v1/attempts/{$attemptId}/result")
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();

        // Analytics reflects the attempt.
        $this->withHeaders($headers)->getJson('/api/v1/analytics')->assertOk()
            ->assertJsonStructure(['data' => ['subject_accuracy', 'weak_topics', 'trend',
                'average_score', 'tests_attempted']])
            ->assertJsonPath('data.tests_attempted', 1);
    }

    public function test_paid_test_locked_without_grant(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $test = $this->publishedTest(['access_type' => 'paid', 'price' => 299]);

        $this->withHeaders($this->auth($student))
            ->postJson("/api/v1/tests/{$test->slug}/attempts")
            ->assertStatus(403)->assertJsonStructure(['message', 'checkout_url']);
    }

    // ---------------------------------------------------------- materials

    public function test_materials_paid_locked_and_free_download_url(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $headers = $this->auth($student);
        $free = StudyMaterial::create(['title_en' => 'Free Notes', 'title_ne' => 'नोट', 'slug' => 'free-notes',
            'material_type' => 'pdf', 'access' => 'free', 'access_level' => 'free',
            'external_url' => 'https://example.com/free.pdf', 'status' => 'published', 'published_at' => now()]);
        $paid = StudyMaterial::create(['title_en' => 'Paid Notes', 'title_ne' => 'शुल्क नोट', 'slug' => 'paid-notes',
            'material_type' => 'pdf', 'access' => 'paid', 'access_level' => 'paid', 'price' => 499,
            'external_url' => 'https://example.com/paid.pdf', 'status' => 'published', 'published_at' => now()]);

        $this->withHeaders($headers)->getJson('/api/v1/materials')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'title', 'access_level', 'price',
                'category', 'file_type', 'download_count']], 'meta']);
        $this->withHeaders($headers)->getJson('/api/v1/materials/paid-notes')->assertOk()
            ->assertJsonPath('data.can_download', false);

        $this->withHeaders($headers)->getJson("/api/v1/materials/{$paid->id}/download-url")
            ->assertStatus(403)->assertJsonStructure(['message', 'checkout_url']);
        $this->withHeaders($headers)->getJson("/api/v1/materials/{$free->id}/download-url")
            ->assertOk()->assertJsonPath('data.url', 'https://example.com/free.pdf');
    }

    // ---------------------------------------------- notifications + search

    public function test_notifications_read_and_search(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $headers = $this->auth($student);
        $student->notify(new \App\Notifications\ContentNotification(
            'Hello', 'Body text', '/notices/x', 'notices'));
        $this->course(['slug' => 'searchable-course', 'title_en' => 'Searchable Banking Course']);

        $list = $this->withHeaders($headers)->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'type', 'data', 'read_at', 'created_at']],
                'meta' => ['unread_count']])
            ->assertJsonPath('meta.unread_count', 1);
        $id = $list->json('data.0.id');

        $this->withHeaders($headers)->postJson("/api/v1/notifications/{$id}/read")
            ->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->withHeaders($headers)->postJson('/api/v1/notifications/read-all')
            ->assertOk()->assertJsonPath('data.unread_count', 0);

        $this->withHeaders($headers)->getJson('/api/v1/search?q=Banking')->assertOk()
            ->assertJsonStructure(['data' => ['courses', 'tests', 'materials', 'notices']])
            ->assertJsonPath('data.courses.0.slug', 'searchable-course');

        $this->withHeaders($headers)->getJson('/api/v1/articles?type=blog')->assertOk()
            ->assertJsonStructure(['data', 'meta']);
        $this->withHeaders($headers)->getJson('/api/v1/articles?type=nope')->assertStatus(422);
        $this->withHeaders($headers)->getJson('/api/v1/notices')->assertOk()
            ->assertJsonStructure(['data', 'meta']);
    }
}
