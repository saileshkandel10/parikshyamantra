<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Roles;
use App\Models\AccountDeletionRequest;
use App\Models\Article;
use App\Models\AttemptQuestion;
use App\Models\AuditLog;
use App\Models\Bookmark;
use App\Models\CmsPage;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExamOrganization;
use App\Models\ExamTest;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Question;
use App\Models\StudentExamGoal;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Models\TestVersion;
use App\Models\Topic;
use App\Models\User;
use App\Services\MobileToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Mobile Phases 4-9 backend endpoints (see docs/API.md). */
class MobilePhases4To9Test extends TestCase
{
    use RefreshDatabase;

    private function auth(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.app(MobileToken::class)->issue($user, 'test')];
    }

    private function publishedTest(User $creator, array $over = []): ExamTest
    {
        $test = ExamTest::create(array_merge([
            'slug' => 'test-'.uniqid(), 'title_en' => 'Mock Test', 'title_ne' => 'मक परीक्षा',
            'created_by' => $creator->id, 'visibility' => 'platform', 'status' => 'published',
            'test_type' => 'mock', 'duration_minutes' => 30, 'total_marks' => 10,
            'passing_marks' => 4, 'access_type' => 'free', 'published_at' => now(),
            'instructions_en' => 'Answer all questions.', 'instructions_ne' => 'सबै प्रश्नको उत्तर दिनुहोस्।',
            'negative_marking_mode' => 'per_question', 'negative_marks_global' => 0.25,
            'max_attempts' => 3,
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

    private function scenario(): array
    {
        $student = $this->makeUser(Roles::STUDENT);
        $other = $this->makeUser(Roles::STUDENT);
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);

        $loksewa = ExaminationCategory::create([
            'slug' => 'government-loksewa', 'name_en' => 'Government & Loksewa',
            'name_ne' => 'सरकारी तथा लोकसेवा', 'is_active' => true, 'sort_order' => 1,
        ]);
        $banking = ExaminationCategory::create([
            'slug' => 'banking-finance', 'name_en' => 'Banking & Finance',
            'name_ne' => 'बैंकिङ', 'is_active' => true, 'sort_order' => 2,
        ]);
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
        Examination::create([
            'examination_category_id' => $banking->id, 'slug' => 'banking-assistant',
            'name_en' => 'Banking Assistant', 'name_ne' => 'बैंकिङ सहायक',
            'is_active' => true, 'sort_order' => 1,
        ]);
        Examination::create([
            'examination_category_id' => $loksewa->id, 'slug' => 'inactive-exam',
            'name_en' => 'Inactive Exam', 'name_ne' => 'निष्क्रिय',
            'is_active' => false, 'sort_order' => 9,
        ]);

        $subject = Subject::create([
            'slug' => 'general-knowledge', 'name_en' => 'General Knowledge',
            'name_ne' => 'सामान्य ज्ञान', 'code' => 'GK', 'is_active' => true,
        ]);
        $topic = Topic::create([
            'subject_id' => $subject->id, 'slug' => 'geography',
            'name_en' => 'Geography of Nepal', 'name_ne' => 'नेपालको भूगोल', 'is_active' => true,
        ]);
        $version = SyllabusVersion::create([
            'examination_id' => $kharidar->id, 'title_en' => 'Kharidar Syllabus 2082',
            'title_ne' => 'खरिदार पाठ्यक्रम', 'version_label' => '2082',
            'status' => 'published', 'is_current' => true, 'is_active' => true,
            'published_at' => now(),
        ]);
        $version->subjects()->attach($subject->id, [
            'full_marks' => 100, 'pass_marks' => 40, 'weightage' => 50, 'sort_order' => 1,
        ]);
        SyllabusItem::create([
            'syllabus_version_id' => $version->id, 'subject_id' => $subject->id,
            'topic_id' => $topic->id, 'title_en' => 'Rivers of Nepal',
            'title_ne' => 'नेपालका नदीहरू', 'marks' => 5, 'is_active' => true, 'sort_order' => 1,
        ]);
        SyllabusVersion::create([
            'examination_id' => $kharidar->id, 'title_en' => 'Draft Syllabus',
            'title_ne' => 'मस्यौदा', 'version_label' => 'draft',
            'status' => 'draft', 'is_current' => false, 'is_active' => true,
        ]);

        $paidCourse = Course::create([
            'slug' => 'kharidar-course', 'title_en' => 'Kharidar Complete Course',
            'title_ne' => 'खरिदार कोर्स', 'teacher_id' => $teacher->id,
            'examination_id' => $kharidar->id, 'examination_category_id' => $loksewa->id,
            'level' => 'beginner', 'language_mode' => 'bilingual',
            'access_type' => 'paid', 'price' => 1500, 'currency' => 'NPR',
            'status' => 'published', 'published_at' => now(),
        ]);
        $lesson = $paidCourse->lessons()->create([
            'title_en' => 'Video Lesson', 'title_ne' => 'भिडियो पाठ', 'lesson_type' => 'video',
            'video_url' => 'https://example.com/video', 'duration_minutes' => 10,
            'status' => 'published', 'sort_order' => 1, 'is_free_preview' => false,
        ]);
        $freeCourse = Course::create([
            'slug' => 'free-course', 'title_en' => 'Free Starter Course',
            'title_ne' => 'निःशुल्क कोर्स', 'teacher_id' => $teacher->id,
            'examination_category_id' => $banking->id, 'level' => 'beginner',
            'language_mode' => 'bilingual', 'access_type' => 'free', 'price' => 0,
            'status' => 'published', 'published_at' => now(),
        ]);

        $test = $this->publishedTest($teacher, [
            'slug' => 'kharidar-mock', 'title_en' => 'Kharidar Mock',
            'examination_id' => $kharidar->id, 'examination_category_id' => $loksewa->id,
        ]);

        $material = StudyMaterial::create([
            'slug' => 'kharidar-notes', 'title_en' => 'Kharidar Notes', 'title_ne' => 'नोट',
            'status' => 'published', 'published_at' => now(), 'publish_at' => now()->subHour(),
            'examination_id' => $kharidar->id, 'examination_category_id' => $loksewa->id,
            'access_level' => 'free', 'access' => 'free',
        ]);
        $article = Article::create([
            'type' => 'blog', 'slug' => 'study-tips', 'title_en' => 'Study Tips',
            'title_ne' => 'अध्ययन टिप्स', 'excerpt_en' => 'Tips.', 'body_en' => '<p>Body</p>',
            'status' => 'published', 'publish_at' => now()->subHour(),
            'published_at' => now()->subHour(),
        ]);

        StudentExamGoal::create([
            'user_id' => $student->id, 'examination_category_id' => $loksewa->id,
            'is_primary' => true,
        ]);

        return compact('student', 'other', 'teacher', 'loksewa', 'banking', 'kharidar',
            'subject', 'topic', 'version', 'paidCourse', 'freeCourse', 'lesson',
            'test', 'material', 'article');
    }

    // ------------------------------------------------------------ Phase 4

    public function test_examinations_list_filters_counts_and_auth(): void
    {
        $s = $this->scenario();

        $this->getJson('/api/v1/examinations')->assertUnauthorized();
        $this->getJson('/api/v1/subjects')->assertUnauthorized();
        $this->getJson('/api/v1/student/examination-goals')->assertUnauthorized();

        $res = $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/examinations?category_id='.$s['loksewa']->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1) // inactive exam excluded
            ->assertJsonPath('data.0.slug', 'loksewa-kharidar')
            ->assertJsonPath('data.0.title', 'Loksewa Kharidar')
            ->assertJsonPath('data.0.title_ne', 'लोकसेवा खरिदार')
            ->assertJsonPath('data.0.category.id', $s['loksewa']->id)
            ->assertJsonPath('data.0.organization.name_en', 'Public Service Commission')
            ->assertJsonPath('data.0.tests_count', 1)
            ->assertJsonPath('data.0.materials_count', 1)
            ->assertJsonPath('data.0.courses_count', 1)
            ->assertJsonPath('data.0.resources_count', 3);
        $this->assertArrayHasKey('description', $res->json('data.0'));

        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/examinations?q=Banking')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'banking-assistant');
    }

    public function test_examination_detail_syllabus_grouped_and_related(): void
    {
        $s = $this->scenario();

        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/examinations/loksewa-kharidar')
            ->assertOk()
            ->assertJsonPath('data.slug', 'loksewa-kharidar')
            ->assertJsonCount(1, 'data.syllabus_versions') // draft excluded
            ->assertJsonPath('data.syllabus_versions.0.version_label', '2082')
            ->assertJsonPath('data.syllabus_versions.0.is_current', true)
            ->assertJsonPath('data.syllabus_versions.0.subjects.0.name_en', 'General Knowledge')
            ->assertJsonPath('data.syllabus_versions.0.subjects.0.full_marks', 100)
            ->assertJsonPath('data.syllabus_versions.0.subjects.0.topics.0.name_en', 'Geography of Nepal')
            ->assertJsonPath('data.syllabus_versions.0.subjects.0.topics.0.items.0.title_en', 'Rivers of Nepal')
            ->assertJsonPath('data.subjects.0.id', $s['subject']->id)
            ->assertJsonPath('data.tests.0.slug', 'kharidar-mock')
            ->assertJsonPath('data.materials.0.slug', 'kharidar-notes')
            ->assertJsonPath('data.courses.0.slug', 'kharidar-course');

        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/examinations/inactive-exam')->assertNotFound();
        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/examinations/nope')->assertNotFound();
    }

    public function test_subjects_filter_and_goals_get(): void
    {
        $s = $this->scenario();

        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/subjects?category_id='.$s['loksewa']->id)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'general-knowledge')
            ->assertJsonPath('data.0.topics_count', 1);
        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/subjects?category_id='.$s['banking']->id)
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/subjects?q=GK')
            ->assertOk()->assertJsonPath('meta.total', 1);

        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/student/examination-goals')
            ->assertOk()
            ->assertJsonPath('data.examination_goals.0', $s['loksewa']->id)
            ->assertJsonPath('data.goals.0.id', $s['loksewa']->id)
            ->assertJsonPath('data.items.0.is_primary', true)
            ->assertJsonPath('data.items.0.category.id', $s['loksewa']->id);
        // Ownership: the other student has no goals.
        $this->withHeaders($this->auth($s['other']))
            ->getJson('/api/v1/student/examination-goals')
            ->assertOk()->assertJsonPath('data.examination_goals', []);
    }

    // ------------------------------------------------------------ Phase 5

    public function test_courses_filters_paid_locked_and_lesson_access(): void
    {
        $s = $this->scenario();
        $h = $this->auth($s['student']);

        $this->withHeaders($h)->getJson('/api/v1/courses?q=Kharidar')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'kharidar-course');
        $this->withHeaders($h)->getJson('/api/v1/courses?category_id='.$s['banking']->id)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'free-course');
        $this->withHeaders($h)->getJson('/api/v1/courses?category=banking-finance')
            ->assertOk()->assertJsonPath('meta.total', 1);
        $this->withHeaders($h)->getJson('/api/v1/courses?free=1')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.is_free', true);

        // Detail curriculum carries no video_url for locked lessons.
        $detail = $this->withHeaders($h)->getJson('/api/v1/courses/kharidar-course')
            ->assertOk()
            ->assertJsonPath('data.locked', true)
            ->assertJsonPath('data.checkout_available', false)
            ->assertJsonPath('data.price', 1500)
            ->assertJsonPath('data.lessons.0.accessible', false);
        $this->assertArrayNotHasKey('video_url', $detail->json('data.lessons.0'));

        // Paid enroll is honestly locked; lesson stays inaccessible.
        $this->withHeaders($h)->postJson('/api/v1/courses/kharidar-course/enroll')
            ->assertForbidden()
            ->assertJsonPath('enrolled', false)
            ->assertJsonPath('locked', true)
            ->assertJsonPath('price', 1500)
            ->assertJsonPath('checkout_available', false);
        $this->withHeaders($h)->getJson('/api/v1/lessons/'.$s['lesson']->id)
            ->assertForbidden();

        // Free enroll works; my-courses carries progress counters.
        $this->withHeaders($h)->postJson('/api/v1/courses/free-course/enroll')
            ->assertCreated()->assertJsonPath('data.enrolled', true);
        $this->withHeaders($h)->getJson('/api/v1/my-courses')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'free-course')
            ->assertJsonPath('data.0.completed_lessons', 0)
            ->assertJsonPath('data.0.total_lessons', 0)
            ->assertJsonPath('data.0.progress', 0);
    }

    // ------------------------------------------------------------ Phase 6

    public function test_attempts_history_ownership_and_test_detail_instructions(): void
    {
        $s = $this->scenario();
        $mine = $this->attempt($s['student'], $s['test']);
        $this->attempt($s['other'], $s['test'], ['attempt_number' => 1]);
        $unreleased = $this->attempt($s['student'], $s['test'], [
            'attempt_number' => 2, 'result_released_at' => null,
            'submitted_at' => now()->subMinutes(5),
        ]);

        $this->getJson('/api/v1/student/attempts')->assertUnauthorized();

        $res = $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/student/attempts')
            ->assertOk()->assertJsonPath('meta.total', 2)
            // Newest first; unreleased score hidden.
            ->assertJsonPath('data.0.id', $unreleased->id)
            ->assertJsonPath('data.0.score', null)
            ->assertJsonPath('data.0.result_released', false)
            ->assertJsonPath('data.1.id', $mine->id)
            ->assertJsonPath('data.1.test.slug', 'kharidar-mock')
            ->assertJsonPath('data.1.test_title', 'Kharidar Mock')
            ->assertJsonPath('data.1.score', 8)
            ->assertJsonPath('data.1.percentage', 80)
            ->assertJsonPath('data.1.status', 'submitted');
        $this->assertNotNull($res->json('data.1.submitted_at'));

        $detail = $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/tests/kharidar-mock')
            ->assertOk()
            ->assertJsonPath('data.instructions_en', 'Answer all questions.')
            ->assertJsonPath('data.duration_minutes', 30)
            ->assertJsonPath('data.questions_count', 0)
            ->assertJsonPath('data.total_marks', 10)
            ->assertJsonPath('data.negative_marks', 0.25)
            ->assertJsonPath('data.negative_marking_mode', 'per_question')
            ->assertJsonPath('data.attempts_used', 2)
            ->assertJsonPath('data.attempts_limit', 3)
            ->assertJsonPath('data.is_available', true)
            ->assertJsonPath('data.availability.is_available', true);
        // No answers anywhere in the detail payload.
        $this->assertStringNotContainsString('answer_key', json_encode($detail->json()));
        $this->assertStringNotContainsString('is_correct', json_encode($detail->json()));
    }

    // ------------------------------------------------------------ Phase 7

    public function test_bookmarks_toggle_list_delete_and_ownership(): void
    {
        $s = $this->scenario();
        $h = $this->auth($s['student']);

        $this->getJson('/api/v1/bookmarks')->assertUnauthorized();

        // Create by slug (material), toggle off by id, create again.
        $created = $this->withHeaders($h)->postJson('/api/v1/bookmarks', [
            'type' => 'material', 'slug' => 'kharidar-notes',
        ])->assertCreated()
            ->assertJsonPath('data.bookmarked', true)
            ->assertJsonPath('data.bookmark.type', 'material')
            ->assertJsonPath('data.bookmark.slug', 'kharidar-notes')
            ->assertJsonPath('data.bookmark.item.title', 'Kharidar Notes');
        $bookmarkId = $created->json('data.bookmark.id');
        $this->assertDatabaseHas('bookmarks', [
            'user_id' => $s['student']->id, 'bookmarkable_type' => 'study_material',
            'bookmarkable_id' => $s['material']->id,
        ]);

        $this->withHeaders($h)->postJson('/api/v1/bookmarks', [
            'type' => 'material', 'id' => $s['material']->id,
        ])->assertOk()->assertJsonPath('data.bookmarked', false);
        $this->assertDatabaseCount('bookmarks', 0);

        foreach ([['course', $s['paidCourse']->id], ['article', $s['article']->id],
                  ['test', $s['test']->id], ['material', $s['material']->id]] as [$type, $id]) {
            $this->withHeaders($h)->postJson('/api/v1/bookmarks', ['type' => $type, 'id' => $id])
                ->assertCreated()->assertJsonPath('data.bookmark.type', $type);
        }

        $list = $this->withHeaders($h)->getJson('/api/v1/bookmarks')
            ->assertOk()->assertJsonPath('meta.total', 4);
        $this->assertEqualsCanonicalizing(
            ['material', 'course', 'article', 'test'],
            collect($list->json('data'))->pluck('type')->all());
        $this->withHeaders($h)->getJson('/api/v1/bookmarks?type=course')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.item.slug', 'kharidar-course');

        // Invalid type / missing identifier / invisible item.
        $this->withHeaders($h)->postJson('/api/v1/bookmarks', ['type' => 'nope', 'id' => 1])
            ->assertUnprocessable();
        $this->withHeaders($h)->postJson('/api/v1/bookmarks', ['type' => 'course'])
            ->assertUnprocessable();
        $this->withHeaders($h)->postJson('/api/v1/bookmarks', ['type' => 'course', 'id' => 99999])
            ->assertNotFound();

        // Ownership: other student sees none and cannot delete mine.
        $mine = Bookmark::where('user_id', $s['student']->id)->first();
        $this->withHeaders($this->auth($s['other']))->getJson('/api/v1/bookmarks')
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->withHeaders($this->auth($s['other']))
            ->deleteJson('/api/v1/bookmarks/'.$mine->id)->assertNotFound();
        $this->withHeaders($h)->deleteJson('/api/v1/bookmarks/'.$mine->id)
            ->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('bookmarks', ['id' => $mine->id]);
    }

    public function test_cms_page_public_published_only_and_help_fallback(): void
    {
        CmsPage::create([
            'slug' => 'terms', 'title_en' => 'Terms of Service', 'title_ne' => 'सेवा सर्तहरू',
            'body_en' => '<p>Terms body</p>', 'status' => 'published',
            'publish_at' => now()->subHour(), 'published_at' => now()->subHour(),
        ]);
        CmsPage::create([
            'slug' => 'faq', 'title_en' => 'Frequently Asked Questions',
            'body_en' => '<p>FAQ body</p>', 'status' => 'published',
            'publish_at' => now()->subHour(), 'published_at' => now()->subHour(),
        ]);
        CmsPage::create([
            'slug' => 'privacy', 'title_en' => 'Privacy Policy',
            'body_en' => '<p>Draft</p>', 'status' => 'draft',
        ]);

        // Public: no token needed.
        $this->getJson('/api/v1/pages/terms')->assertOk()
            ->assertJsonPath('data.slug', 'terms')
            ->assertJsonPath('data.title', 'Terms of Service')
            ->assertJsonPath('data.body_en', '<p>Terms body</p>');
        $this->getJson('/api/v1/pages/help')->assertOk()
            ->assertJsonPath('data.slug', 'faq');
        $this->getJson('/api/v1/pages/privacy')->assertNotFound(); // draft
        $this->getJson('/api/v1/pages/nope')->assertNotFound();
    }

    // ------------------------------------------------------------ Phase 8

    public function test_analytics_detailed_fields_from_real_attempts(): void
    {
        $s = $this->scenario();
        $attempt = $this->attempt($s['student'], $s['test'], [
            'submitted_at' => now()->subDays(20), 'started_at' => now()->subDays(20),
        ]);
        $mk = function (bool $correct, string $difficulty, float $awarded, int $seconds) use ($s, $attempt) {
            $q = Question::create([
                'uuid' => (string) Str::uuid(), 'type' => 'single_choice',
                'status' => 'published', 'difficulty' => $difficulty,
                'subject_id' => $s['subject']->id, 'created_by' => $s['teacher']->id,
                'visibility' => 'platform',
            ]);
            $version = \App\Models\QuestionVersion::create([
                'question_id' => $q->id, 'version_number' => 1,
                'snapshot' => ['type' => 'single_choice', 'difficulty' => $difficulty],
                'content_hash' => hash('sha256', (string) $q->id),
                'created_by' => $s['teacher']->id,
            ]);
            AttemptQuestion::create([
                'exam_attempt_id' => $attempt->id, 'question_id' => $q->id,
                'question_version_id' => $version->id, 'subject_id' => $s['subject']->id,
                'topic_id' => $s['topic']->id, 'sort_order' => 1,
                'snapshot' => ['type' => 'single_choice', 'difficulty' => $difficulty],
                'answer_key' => ['selected' => [1]], 'marks' => 1, 'negative_marks' => 0.25,
                'answer' => ['selected' => [$correct ? 1 : 2]],
                'is_correct' => $correct, 'marks_awarded' => $awarded,
                'time_spent_seconds' => $seconds,
            ]);
        };
        $mk(true, 'easy', 1, 30);
        $mk(false, 'hard', -0.25, 90);
        $mk(false, 'hard', -0.25, 60);

        $this->getJson('/api/v1/analytics')->assertUnauthorized();

        $res = $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/analytics')->assertOk();
        foreach (['subject_accuracy', 'topic_accuracy', 'weak_topics',
                  'difficulty_accuracy', 'score_trend', 'trend', 'streak',
                  'revision_due', 'time_per_question', 'negative_marks_lost',
                  'average_score', 'tests_attempted', 'overall_accuracy'] as $key) {
            $this->assertArrayHasKey($key, $res->json('data'), "missing {$key}");
        }
        $res->assertJsonPath('data.subject_accuracy.0.subject', 'General Knowledge')
            ->assertJsonPath('data.subject_accuracy.0.attempted', 3)
            ->assertJsonPath('data.subject_accuracy.0.correct', 1)
            ->assertJsonPath('data.topic_accuracy.0.topic', 'Geography of Nepal')
            ->assertJsonPath('data.weak_topics.0.topic', 'Geography of Nepal')
            ->assertJsonPath('data.negative_marks_lost', 0.5)
            ->assertJsonPath('data.time_per_question.avg_seconds', 60)
            ->assertJsonPath('data.time_per_question.timed_questions', 3)
            ->assertJsonPath('data.score_trend.0.percentage', 80)
            ->assertJsonPath('data.tests_attempted', 1);
        $difficulties = collect($res->json('data.difficulty_accuracy'))->keyBy('difficulty');
        $this->assertSame(100.0, (float) $difficulties['easy']['accuracy']);
        $this->assertSame(0.0, (float) $difficulties['hard']['accuracy']);
        // 20-day-old weak topic is due for revision.
        $this->assertSame('Geography of Nepal', $res->json('data.revision_due.0.topic'));

        // Empty state for a student with no attempts: honest zeros/nulls.
        $empty = $this->withHeaders($this->auth($s['other']))
            ->getJson('/api/v1/analytics')->assertOk();
        $empty->assertJsonPath('data.subject_accuracy', [])
            ->assertJsonPath('data.negative_marks_lost', 0)
            ->assertJsonPath('data.time_per_question.avg_seconds', null)
            ->assertJsonPath('data.streak', 0);
    }

    // ------------------------------------------------------------ Phase 9

    public function test_orders_isolation_items_and_invoice(): void
    {
        $s = $this->scenario();
        $order = Order::create([
            'user_id' => $s['student']->id, 'item_type' => 'course',
            'item_id' => $s['paidCourse']->id, 'amount' => 1500, 'subtotal' => 1500,
            'discount' => 0, 'tax' => 0, 'total' => 1500, 'currency' => 'NPR',
            'status' => 'paid', 'payment_method' => 'bank_transfer', 'paid_at' => now(),
        ]);
        $order->items()->create([
            'item_type' => 'course', 'item_id' => $s['paidCourse']->id,
            'title_snapshot' => 'Kharidar Complete Course', 'price' => 1500,
            'discount' => 0, 'tax' => 0, 'total' => 1500,
            'fulfillment_status' => 'fulfilled',
        ]);
        $invoice = Invoice::create([
            'user_id' => $s['student']->id, 'order_id' => $order->id,
            'invoice_number' => 'INV-TEST-1', 'items' => [], 'subtotal' => 1500,
            'discount' => 0, 'tax' => 0, 'total' => 1500, 'currency' => 'NPR',
            'status' => 'paid', 'issued_at' => now(), 'paid_at' => now(),
        ]);
        Order::create([
            'user_id' => $s['other']->id, 'item_type' => 'course',
            'item_id' => $s['paidCourse']->id, 'amount' => 1500, 'total' => 1500,
            'currency' => 'NPR', 'status' => 'pending',
        ]);

        $this->getJson('/api/v1/student/orders')->assertUnauthorized();

        $this->withHeaders($this->auth($s['student']))
            ->getJson('/api/v1/student/orders')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.total', 1500)
            ->assertJsonPath('data.0.status', 'paid')
            ->assertJsonPath('data.0.items.0.title', 'Kharidar Complete Course')
            ->assertJsonPath('data.0.invoice_number', 'INV-TEST-1')
            ->assertJsonPath('data.0.invoice_url', url('/student/invoices/'.$invoice->id));

        $this->withHeaders($this->auth($s['other']))
            ->getJson('/api/v1/student/orders')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.invoice_url', null);
    }

    public function test_delete_account_request_audited_idempotent_and_not_deleted(): void
    {
        $s = $this->scenario();
        $h = $this->auth($s['student']);

        $this->postJson('/api/v1/student/delete-account-request', ['reason' => 'x'])
            ->assertUnauthorized();

        $this->withHeaders($h)->postJson('/api/v1/student/delete-account-request', [
            'reason' => 'No longer preparing.',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.reason', 'No longer preparing.')
            ->assertJsonPath('data.already_requested', false)
            ->assertJsonPath('data.account_deleted', false);

        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $s['student']->id, 'status' => 'pending',
            'reason' => 'No longer preparing.',
        ]);
        $this->assertSame(1, AuditLog::where('action', 'account.deletion_requested')
            ->where('actor_id', $s['student']->id)->count());
        // Account untouched and still usable.
        $this->assertDatabaseHas('users', ['id' => $s['student']->id, 'status' => 'active']);
        $this->withHeaders($h)->getJson('/api/v1/me')->assertOk();

        // Second request returns the pending one, no duplicate row.
        $this->withHeaders($h)->postJson('/api/v1/student/delete-account-request', [
            'reason' => 'Again',
        ])->assertOk()->assertJsonPath('data.already_requested', true);
        $this->assertSame(1, AccountDeletionRequest::where('user_id', $s['student']->id)->count());
    }
}
