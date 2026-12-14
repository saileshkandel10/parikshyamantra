<?php
namespace Tests\Feature\AnalyticsAi;

use App\Domain\AI\AiService;
use App\Domain\AI\AiSettings;
use App\Domain\AI\SummarizerService;
use App\Domain\Analytics\AdminAnalyticsService;
use App\Domain\Analytics\TeacherAnalyticsService;
use App\Domain\Identity\Roles;
use App\Domain\Student\StudentAnalyticsService;
use App\Models\AiUsageLog;
use App\Models\AttemptQuestion;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\LearningActivity;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionExplanationDraft;
use App\Models\QuestionVersion;
use App\Models\StudyPlan;
use App\Models\Subject;
use App\Models\TestVersion;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyticsAiTest extends TestCase
{
    use RefreshDatabase;

    private function subjectTopic(): array
    {
        $subject = Subject::create(['name_en' => 'General Knowledge', 'name_ne' => 'सामान्य ज्ञान',
            'slug' => 'gk-' . uniqid(), 'is_active' => true]);
        $topic = Topic::create(['subject_id' => $subject->id, 'name_en' => 'Geography',
            'name_ne' => 'भूगोल', 'slug' => 'geo-' . uniqid(), 'is_active' => true]);
        return [$subject, $topic];
    }

    private function question(User $creator, Subject $subject, Topic $topic): Question
    {
        $q = Question::create(['type' => 'single_choice', 'status' => 'published', 'difficulty' => 'medium',
            'marks' => 1, 'negative_marks' => 0.25, 'subject_id' => $subject->id, 'topic_id' => $topic->id,
            'created_by' => $creator->id, 'language_mode' => 'english', 'visibility' => 'platform',
            'current_version' => 1]);
        $q->translations()->create(['locale' => 'en', 'stem' => 'What is the capital of Nepal?']);
        foreach (['Kathmandu', 'Pokhara'] as $i => $text) {
            $opt = $q->options()->create(['sort_order' => $i, 'is_correct' => $i === 0]);
            $opt->translations()->create(['locale' => 'en', 'body' => $text]);
        }
        $version = QuestionVersion::create(['question_id' => $q->id, 'version_number' => 1,
            'snapshot' => [], 'content_hash' => hash('sha256', (string) $q->id), 'created_by' => $creator->id]);
        $q->forceFill(['published_version_id' => $version->id])->save();
        return $q->fresh();
    }

    private function attemptWithQuestions(User $student, User $creator, array $rows, array $attemptOver = []): ExamAttempt
    {
        [$subject, $topic] = $this->subjectTopic();
        $test = ExamTest::create(['slug' => 'test-' . uniqid(), 'title_en' => 'Mock', 'title_ne' => 'मक',
            'created_by' => $creator->id, 'visibility' => 'platform', 'status' => 'published',
            'test_type' => 'mock', 'duration_minutes' => 30, 'total_marks' => 10,
            'access_type' => 'free', 'published_at' => now(),
            'result_visibility' => 'immediate', 'answer_key_release' => 'after_result']);
        $version = TestVersion::create(['exam_test_id' => $test->id, 'version_number' => 1,
            'snapshot' => ['items' => []], 'content_hash' => hash('sha256', (string) $test->id),
            'created_by' => $creator->id]);
        $test->forceFill(['published_version_id' => $version->id, 'current_version' => 1])->save();
        $attempt = ExamAttempt::create(array_merge([
            'exam_test_id' => $test->id, 'test_version_id' => $version->id, 'user_id' => $student->id,
            'attempt_number' => 1, 'status' => 'submitted', 'started_at' => now()->subHour(),
            'expires_at' => now()->subMinutes(30), 'submitted_at' => now()->subMinutes(30),
            'total_marks' => 10, 'score' => 5, 'percentage' => 50, 'passed' => true,
            'result_released_at' => now()->subMinutes(30),
        ], $attemptOver));
        foreach ($rows as $i => $row) {
            $q = $this->question($creator, $subject, $topic);
            AttemptQuestion::create([
                'exam_attempt_id' => $attempt->id, 'question_id' => $q->id,
                'question_version_id' => $q->published_version_id,
                'subject_id' => $subject->id, 'topic_id' => $topic->id, 'sort_order' => $i,
                'snapshot' => ['difficulty' => $row['difficulty'] ?? 'medium',
                    'translations' => ['en' => ['stem' => 'What is the capital of Nepal?']],
                    'options' => [['id' => 1], ['id' => 2]], 'mapping' => ['topic_id' => $topic->id]],
                'answer_key' => ['correct_keys' => [0]],
                'marks' => 1, 'negative_marks' => 0.25,
                'answer' => $row['answer'] ?? ['selected' => [0]],
                'is_correct' => $row['correct'] ?? true,
                'marks_awarded' => $row['awarded'] ?? (($row['correct'] ?? true) ? 1 : -0.25),
                'time_spent_seconds' => $row['time'] ?? 30,
            ]);
        }
        return $attempt->fresh();
    }

    public function test_student_analytics_math_time_consistency_trends(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        // 4 questions: 1 correct fast, 3 incorrect slow with negative marks.
        $this->attemptWithQuestions($student, $teacher, [
            ['correct' => true, 'time' => 20],
            ['correct' => false, 'time' => 100, 'answer' => ['selected' => [1]]],
            ['correct' => false, 'time' => 80, 'answer' => ['selected' => [1]]],
            ['correct' => false, 'time' => 60, 'answer' => ['selected' => [1]]],
        ]);
        foreach ([0, 1, 2, 3] as $d) {
            LearningActivity::create(['user_id' => $student->id, 'activity_type' => 'lesson_completed',
                'occurred_at' => now()->subDays($d)]);
        }
        $d = app(StudentAnalyticsService::class)->detailed($student, 30);
        $this->assertSame(25.0, $d['totals']['accuracy']);
        $this->assertSame(65.0, $d['time']['avg_seconds']);
        $this->assertSame(20.0, $d['time']['avg_correct_seconds']);
        $this->assertSame(80.0, $d['time']['avg_incorrect_seconds']);
        $this->assertNotNull($d['time']['insight']);
        $this->assertSame(0.75, $d['negative_mark_loss']);
        $this->assertCount(1, $d['weak_topics']);
        $this->assertSame('critical', $d['weak_topics'][0]['severity']);
        $this->assertCount(84, $d['consistency']['heatmap']);
        $this->assertGreaterThan(0, $d['consistency']['consistency_score']);
        $this->assertNotEmpty($d['trend']);
        // Page + export work.
        $this->actingAs($student)->get(route('student.analytics', ['range' => '30']))->assertOk();
        $this->actingAs($student)->get(route('student.analytics.export'))->assertOk();
        // Another student sees none of this data.
        $other = $this->makeUser(Roles::STUDENT);
        $this->assertSame(0, app(StudentAnalyticsService::class)->detailed($other, 30)['totals']['attempts']);
    }

    public function test_time_spent_clamped_on_save(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $attempt = $this->attemptWithQuestions($student, $teacher, [['correct' => true]],
            ['status' => 'in_progress', 'submitted_at' => null, 'result_released_at' => null,
             'started_at' => now(), 'expires_at' => now()->addMinutes(10)]);
        $aq = $attempt->questions()->first();
        $this->actingAs($student)->postJson(route('student.attempts.save', [$attempt->id, $aq->id]), [
            'answer' => ['selected' => [0]], 'is_marked_for_review' => false,
            'revision' => 0, 'time_spent_seconds' => 999999,
        ])->assertOk();
        $this->assertSame(600, (int) $aq->fresh()->time_spent_seconds); // capped at duration
    }

    public function test_teacher_and_admin_analytics_scoping(): void
    {
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $otherTeacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $course = Course::create(['slug' => 'c-' . uniqid(), 'title_en' => 'Mine', 'title_ne' => 'मेरो',
            'teacher_id' => $teacher->id, 'owner_user_id' => $teacher->id, 'level' => 'all',
            'language_mode' => 'bilingual', 'access_type' => 'free', 'status' => 'published']);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id,
            'status' => 'active', 'enrolled_at' => now(), 'progress_percent' => 40]);

        $mine = app(TeacherAnalyticsService::class)->forTeacher($teacher);
        $this->assertSame(1, $mine['summary']['courses']);
        $this->assertSame(1, $mine['summary']['enrollments']);
        $theirs = app(TeacherAnalyticsService::class)->forTeacher($otherTeacher);
        $this->assertSame(0, $theirs['summary']['courses']);
        $this->actingAs($teacher)->get(route('teacher.analytics'))->assertOk();

        $admin = $this->makeUser(Roles::ACADEMIC_MANAGER);
        $overview = app(AdminAnalyticsService::class)->overview(30, false);
        $this->assertNull($overview['revenue']); // finance-gated
        $this->actingAs($admin)->get(route('admin.analytics'))->assertOk();
        $this->actingAs($student)->get(route('admin.analytics'))->assertForbidden();
    }

    public function test_institution_comparative_isolation(): void
    {
        $owner = $this->makeUser(Roles::INSTITUTION_OWNER);
        $org = Organization::create(['name' => 'Institute A', 'slug' => 'inst-a-' . uniqid(),
            'owner_id' => $owner->id, 'status' => 'active', 'verification_status' => 'verified']);
        $org->members()->attach($owner->id, ['membership_role' => 'owner', 'status' => 'active']);
        $outsider = $this->makeUser(Roles::INSTITUTION_OWNER);
        $this->actingAs($owner)->get(route('institution.org.analytics', $org->slug))->assertOk();
        $this->actingAs($outsider)->get(route('institution.org.analytics', $org->slug))->assertForbidden();
    }

    public function test_assistant_basic_mode_label_disclaimer_and_active_exam_refusal(): void
    {
        config(['ai.api_key' => null]);
        $student = $this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->get(route('student.assistant'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('mode', 'basic')
                ->where('modeLabel', fn ($v) => str_contains($v, 'basic mode')));
        $this->actingAs($student)->post(route('student.assistant.send'),
            ['message' => 'What are my weak topics?'])->assertRedirect();
        $msg = \App\Models\AiMessage::where('role', 'assistant')->latest('id')->first();
        $this->assertSame('basic', $msg->mode);
        $this->assertStringContainsString('not an official government answer', $msg->content);

        // Active attempt: refusal.
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $this->attemptWithQuestions($student, $teacher, [['correct' => true]],
            ['status' => 'in_progress', 'submitted_at' => null, 'result_released_at' => null,
             'started_at' => now(), 'expires_at' => now()->addMinutes(20)]);
        $this->actingAs($student)->post(route('student.assistant.send'),
            ['message' => 'What is the answer to this question in my exam?'])->assertRedirect();
        $refusal = \App\Models\AiMessage::where('role', 'assistant')->latest('id')->first();
        $this->assertStringContainsString("can't help with questions from your exam", $refusal->content);
        // Usage log stores hash only, never prompt content.
        $log = AiUsageLog::latest('id')->first();
        $this->assertNotNull($log->prompt_hash);
        $this->assertStringNotContainsString('weak topics', json_encode($log->toArray()));
    }

    public function test_generated_questions_are_draft_review_required_never_published(): void
    {
        config(['ai.api_key' => null]);
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        [$subject, $topic] = $this->subjectTopic();
        $source = 'Kathmandu is the capital city of Nepal and its largest metropolitan area. '
            . 'The Himalayas contain Mount Everest which is the highest mountain on Earth. '
            . 'Nepal is a landlocked country located between India and China in South Asia. '
            . 'The official language of Nepal is Nepali which uses the Devanagari script.';
        $this->actingAs($teacher)->post(route('teacher.ai-questions.generate'), [
            'subject_id' => $subject->id, 'topic_id' => $topic->id, 'type' => 'single_choice',
            'difficulty' => 'medium', 'count' => 3, 'source_text' => $source,
        ])->assertSessionHas('ai_drafts');
        $drafts = session('ai_drafts');
        $this->assertNotEmpty($drafts);
        $this->actingAs($teacher)->post(route('teacher.ai-questions.save'), [
            'input' => ['subject_id' => $subject->id, 'topic_id' => $topic->id,
                'type' => 'single_choice', 'difficulty' => 'medium'],
            'drafts' => $drafts,
        ])->assertSessionHas('success');
        $saved = Question::where('source', 'ai_generated')->get();
        $this->assertNotEmpty($saved);
        foreach ($saved as $q) {
            $this->assertSame('draft', $q->status);
            $this->assertTrue((bool) $q->ai_review_required);
            $this->assertNull($q->published_at);
        }
        // Student cannot generate.
        $student = $this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->get(route('teacher.ai-questions.index'))->assertForbidden();
    }

    public function test_explanation_draft_approval_flow_and_student_explain_gate(): void
    {
        config(['ai.api_key' => null]);
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $reviewer = $this->makeUser(Roles::ACADEMIC_MANAGER);
        $student = $this->makeUser(Roles::STUDENT);
        [$subject, $topic] = $this->subjectTopic();
        $question = $this->question($teacher, $subject, $topic);

        $this->actingAs($teacher)->post(route('teacher.questions.explanation-draft', $question->id))
            ->assertSessionHas('success');
        $draft = QuestionExplanationDraft::firstOrFail();
        $this->assertSame('pending', $draft->status);
        // Not applied before approval.
        $this->assertEmpty($question->fresh()->translations->firstWhere('locale', 'en')->explanation);
        // Teacher cannot approve own draft (no questions.review).
        $this->actingAs($teacher)->post(route('teacher.explanation-drafts.review', $draft->id),
            ['action' => 'approve'])->assertForbidden();
        $this->actingAs($reviewer)->post(route('admin.explanation-drafts.review', $draft->id),
            ['action' => 'approve', 'explanation_en' => 'Kathmandu is the capital of Nepal.'])
            ->assertSessionHas('success');
        $this->assertSame('Kathmandu is the capital of Nepal.',
            $question->fresh()->translations->firstWhere('locale', 'en')->explanation);

        // Student explain: blocked before key release, allowed after.
        $attempt = $this->attemptWithQuestions($student, $teacher, [['correct' => true]],
            ['result_released_at' => null]);
        $aq = $attempt->questions()->first();
        $this->actingAs($student)->postJson(route('student.attempt-questions.explain', $aq->id))
            ->assertForbidden();
        $attempt->forceFill(['result_released_at' => now()])->save();
        $this->actingAs($student)->postJson(route('student.attempt-questions.explain', $aq->id))
            ->assertOk()->assertJsonStructure(['explanation', 'disclaimer']);
    }

    public function test_summarization_extractive_and_planner(): void
    {
        config(['ai.api_key' => null]);
        $student = $this->makeUser(Roles::STUDENT);
        $text = str_repeat('The constitution of Nepal was promulgated in 2015 and establishes a federal democratic republic. '
            . 'Federalism divides power between federal provincial and local governments across seven provinces. '
            . 'The parliament consists of the House of Representatives and the National Assembly. ', 3);
        $result = app(SummarizerService::class)->summarize($student, $text);
        $this->assertSame('basic', $result['mode']);
        $this->assertNotEmpty($result['summary']);
        $this->assertNotEmpty($result['key_points']);

        $this->actingAs($student)->post(route('student.summaries.store'),
            ['title' => 'Constitution notes', 'text' => $text])->assertSessionHas('success');
        $this->assertDatabaseHas('ai_summaries', ['user_id' => $student->id, 'mode' => 'basic']);

        $this->actingAs($student)->post(route('student.planner.generate'), [
            'target_date' => now()->addDays(14)->toDateString(), 'daily_minutes' => 90,
        ])->assertSessionHas('success');
        $plan = StudyPlan::where('user_id', $student->id)->firstOrFail();
        $this->assertGreaterThan(0, $plan->tasks()->count());
        $task = $plan->tasks()->first();
        $this->actingAs($student)->patch(route('student.planner.tasks.update', $task->id),
            ['status' => 'done'])->assertRedirect();
        $this->assertSame('done', $task->fresh()->status);
        // Other student cannot check off.
        $other = $this->makeUser(Roles::STUDENT);
        $this->actingAs($other)->patch(route('student.planner.tasks.update', $task->id),
            ['status' => 'skipped'])->assertForbidden();
    }

    public function test_ai_rate_limit_and_mock_http(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        AiSettings::set('daily_user_limit', 1);
        config(['ai.api_key' => null]);
        $this->actingAs($student)->post(route('student.assistant.send'), ['message' => 'progress?']);
        $this->actingAs($student)->post(route('student.assistant.send'), ['message' => 'progress?'])
            ->assertSessionHas('error');
        AiSettings::set('daily_user_limit', 50);

        // Mock AI HTTP success.
        config(['ai.api_key' => 'test-key', 'ai.base_url' => 'https://ai.example.test/v1', 'ai.model' => 'test-model']);
        Http::fake(['ai.example.test/*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => 'Study a little every day.']]],
                'usage' => ['total_tokens' => 42]], 200)
            ->push(['error' => 'boom'], 500)]);
        $text = app(AiService::class)->chat($student, 'assistant', [['role' => 'user', 'content' => 'tip?']]);
        $this->assertSame('Study a little every day.', $text);
        $this->assertDatabaseHas('ai_usage_logs', ['user_id' => $student->id, 'status' => 'success', 'tokens_estimated' => 42]);

        // Provider failure handled (second sequenced response).
        $this->expectException(\RuntimeException::class);
        app(AiService::class)->chat($student, 'assistant', [['role' => 'user', 'content' => 'tip?']]);
    }

    public function test_ai_settings_central_admin_only(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        $manager = $this->makeUser(Roles::ACADEMIC_MANAGER);
        $this->actingAs($admin)->get(route('admin.ai-settings'))->assertOk();
        $this->actingAs($manager)->get(route('admin.ai-settings'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.ai-settings.update'), [
            'features' => ['assistant' => true, 'question_generation' => false,
                'explanations' => true, 'summarization' => true, 'planner' => true],
            'daily_limit' => 25,
        ])->assertSessionHas('success');
        $this->assertFalse(AiSettings::featureEnabled('question_generation'));
        $this->assertSame(25, AiSettings::dailyLimit());
    }
}
