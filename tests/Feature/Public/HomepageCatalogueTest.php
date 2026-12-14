<?php
namespace Tests\Feature\Public;

use App\Domain\Identity\Roles;
use App\Models\AppWaitlist;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\ExamTest;
use App\Models\ExaminationCategory;
use App\Models\LiveClass;
use App\Models\StudyMaterial;
use App\Models\TestVersion;
use App\Models\User;
use Database\Seeders\ExaminationCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomepageCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        (new ExaminationCategorySeeder)->run();
    }

    private function publishedCourse(array $attrs = []): Course
    {
        return Course::create(array_merge([
            'slug' => 'course-'.Str::random(8), 'title_en' => 'Loksewa Foundation',
            'title_ne' => 'लोकसेवा आधार', 'description_en' => 'Complete preparation.',
            'level' => 'all', 'language_mode' => 'bilingual',
            'access_type' => 'paid', 'price' => 1500, 'compare_at_price' => 3000,
            'currency' => 'NPR', 'status' => 'published', 'published_at' => now(),
            'examination_category_id' => ExaminationCategory::where('slug','government-loksewa')->value('id'),
        ], $attrs));
    }

    private function publishedTest(array $attrs = []): ExamTest
    {
        $owner = $this->makeUser(Roles::INTERNAL_TEACHER);
        $test = ExamTest::create(array_merge([
            'slug' => 'test-'.Str::random(8), 'title_en' => 'Loksewa Free Mock',
            'title_ne' => 'लोकसेवा मक', 'created_by' => $owner->id, 'visibility' => 'platform',
            'test_type' => 'mock', 'status' => 'published', 'published_at' => now(),
            'duration_minutes' => 45, 'access_type' => 'free', 'currency' => 'NPR',
            'examination_category_id' => ExaminationCategory::where('slug','government-loksewa')->value('id'),
        ], $attrs));
        $version = TestVersion::create(['exam_test_id' => $test->id, 'version_number' => 1,
            'snapshot' => ['duration_minutes' => 45, 'total_marks' => 0, 'items' => []],
            'content_hash' => hash('sha256', (string) $test->id), 'created_by' => $owner->id]);
        $test->update(['published_version_id' => $version->id, 'current_version' => 1]);
        return $test->fresh();
    }

    public function test_homepage_shows_real_sections_and_demo_placeholders(): void
    {
        $course = $this->publishedCourse();
        $this->publishedTest();
        $this->publishedCourse(['slug' => 'draft-course', 'title_en' => 'Secret Draft', 'status' => 'draft']);
        LiveClass::create(['course_id' => $course->id, 'host_user_id' => $this->makeUser(Roles::INTERNAL_TEACHER)->id,
            'title_en' => 'GK Live Session',
            'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
            'meeting_url' => 'https://meet.example.com/secret-room', 'status' => 'scheduled']);

        $this->get('/')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Home')
                ->has('examCategories', 14)
                ->has('popularCourses', 1)
                ->where('popularCourses.0.title_en', 'Loksewa Foundation')
                ->where('popularCourses.0.discount_percent', 50)
                ->has('freeTests', 1)
                ->has('liveClasses.upcoming', 1)
                ->where('seo.robots', 'index,follow'))
            ->assertDontSee('Secret Draft')
            ->assertDontSee('secret-room');
    }

    public function test_courses_catalogue_filters_and_detail_hides_lesson_bodies(): void
    {
        $course = $this->publishedCourse();
        CourseLesson::create(['course_id' => $course->id, 'title_en' => 'Intro Lesson',
            'title_ne' => 'परिचय', 'lesson_type' => 'text', 'status' => 'published',
            'body_en' => 'PAID-SECRET-BODY', 'video_url' => 'https://video.example.com/secret',
            'file_path' => 'lessons/secret.pdf', 'duration_minutes' => 20]);
        $this->publishedCourse(['title_en' => 'Banking Basics', 'access_type' => 'free', 'price' => null,
            'compare_at_price' => null,
            'examination_category_id' => ExaminationCategory::where('slug','banking-finance')->value('id')]);

        $this->get('/courses')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Courses/Index')->has('courses.data', 2));
        $this->get('/courses?access=free')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('courses.data', 1)
                ->where('courses.data.0.title_en', 'Banking Basics'));
        $this->get('/courses?category=government-loksewa')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('courses.data', 1));
        $this->get('/courses/'.$course->slug)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Courses/Show')
                ->where('course.title_en', 'Loksewa Foundation')
                ->has('unsectionedLessons', 1)
                ->where('unsectionedLessons.0.title_en', 'Intro Lesson'))
            ->assertDontSee('PAID-SECRET-BODY')
            ->assertDontSee('video.example.com/secret')
            ->assertDontSee('lessons/secret.pdf');
        $draft = $this->publishedCourse(['status' => 'draft']);
        $this->get('/courses/'.$draft->slug)->assertNotFound();
    }

    public function test_mock_tests_filters_and_no_answer_key_leak(): void
    {
        $this->publishedTest();
        $this->publishedTest(['title_en' => 'Banking Paid Mock', 'access_type' => 'paid', 'price' => 499,
            'examination_category_id' => ExaminationCategory::where('slug','banking-finance')->value('id')]);
        $this->publishedTest(['title_en' => 'Loksewa Previous Year 2080', 'is_previous_year' => true]);
        $this->publishedTest(['title_en' => 'Org Only Test', 'visibility' => 'organization']);

        $this->get('/mock-tests')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/MockTests')->has('tests.data', 3))
            ->assertDontSee('Org Only Test')
            ->assertDontSee('correct_option')
            ->assertDontSee('answer_key');
        $this->get('/mock-tests?free=1')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('tests.data', 2));
        $this->get('/mock-tests?type=previous_year')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('tests.data', 1)
                ->where('tests.data.0.title_en', 'Loksewa Previous Year 2080'));
        $this->get('/mock-tests?category=banking-finance')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('tests.data', 1));
    }

    public function test_unified_search_groups_results_without_private_paths(): void
    {
        $this->publishedCourse();
        $this->publishedTest();
        StudyMaterial::create(['slug' => 'loksewa-notes', 'title_en' => 'Loksewa GK Notes',
            'title_ne' => 'नोट', 'material_type' => 'pdf', 'access_level' => 'paid', 'price' => 299,
            'file_path' => 'materials/private-secret.pdf', 'status' => 'published',
            'publish_at' => now()->subHour(), 'published_at' => now()->subHour()]);

        $this->get('/search?q=Loksewa')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Search')
                ->has('results.courses', 1)->has('results.tests', 1)->has('results.materials', 1))
            ->assertDontSee('private-secret.pdf');
        $this->get('/search')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Search')->where('q', ''));
    }

    public function test_mega_menu_and_category_links_resolve(): void
    {
        foreach (['/courses', '/mock-tests', '/resources', '/examinations',
                  '/examinations/category/government-loksewa',
                  '/examinations/category/banking-finance',
                  '/examinations/category/security-forces',
                  '/examinations/category/teaching',
                  '/examinations/category/health',
                  '/examinations/category/entrance-examinations',
                  '/examinations?search=Loksewa', '/mock-tests?free=1',
                  '/mock-tests?type=previous_year', '/current-affairs', '/notices'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_app_waitlist_validation_and_idempotency(): void
    {
        $this->post('/app-waitlist', ['email' => 'not-an-email'])
            ->assertSessionHasErrors('email');
        $this->post('/app-waitlist', ['email' => 'Student@Example.com'])
            ->assertSessionHas('success');
        $this->post('/app-waitlist', ['email' => 'student@example.com'])
            ->assertSessionHas('success');
        $this->assertSame(1, AppWaitlist::count());
        $this->assertDatabaseHas('app_waitlist', ['email' => 'student@example.com']);
    }

    public function test_brand_logo_assets_are_served(): void
    {
        foreach (['logo.png','logo-white.png','logo-icon.png','favicon-32.png','icon-192.png',
                  'icon-512.png','apple-touch-icon.png','og-image.png'] as $file) {
            $response = $this->get('/images/'.$file);
            $response->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->assertStringStartsWith("\x89PNG", $response->getContent());
        }
        $this->get('/images/not-a-logo.png')->assertNotFound();
        $this->get('/site.webmanifest')->assertOk()
            ->assertJsonPath('name', 'ParikshyaMantra');
    }

    public function test_guest_and_authenticated_header_states(): void
    {
        $this->get('/')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('auth.user', null));
        $student = $this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->get('/')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('auth.user.id', $student->id));
        // Guest hitting a student test start is sent to login.
        $test = $this->publishedTest();
        auth()->logout();
        $this->get('/student/tests/'.$test->id)->assertRedirect('/login');
    }
}
