<?php

namespace Tests\Feature;

use App\Domain\Identity\DemoAccounts;
use App\Domain\Identity\Roles;
use App\Models\Article;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Examination;
use App\Models\ExamTest;
use App\Models\HomepageBanner;
use App\Models\LiveClass;
use App\Models\Notice;
use App\Models\ProductPackage;
use App\Models\Question;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rich labeled Demo content (ensureRichDemoContent): homepage sections
 * full, idempotent across repeated ensure() runs, login panel unchanged.
 */
class DemoRichContentTest extends TestCase
{
    use RefreshDatabase;

    private function counts(): array
    {
        return [
            'users' => User::count(),
            'courses' => Course::count(),
            'lessons' => \App\Models\CourseLesson::count(),
            'live_classes' => LiveClass::count(),
            'questions' => Question::where('code', 'like', 'DEMO-Q%')->count(),
            'tests' => ExamTest::count(),
            'materials' => StudyMaterial::count(),
            'notices' => Notice::count(),
            'articles' => Article::count(),
            'examinations' => Examination::where('slug', 'like', 'demo-%')->count(),
            'packages' => ProductPackage::count(),
            'banners' => HomepageBanner::count(),
            'enrollments' => Enrollment::count(),
        ];
    }

    public function test_rich_demo_content_is_created_and_idempotent(): void
    {
        $this->seedRoles();
        config([
            'identity.demo.enabled' => true,
            'identity.demo.password' => 'Demo@Test2026!',
        ]);

        $this->assertTrue(app(DemoAccounts::class)->ensure(force: true));
        $first = $this->counts();

        // Second run: no duplicates anywhere.
        $this->assertTrue(app(DemoAccounts::class)->ensure(force: true));
        $this->assertSame($first, $this->counts(), 'ensure() must be idempotent');

        // Homepage-full minimums.
        $this->assertGreaterThanOrEqual(7, Course::where('slug', 'like', 'demo-%')
            ->where('status', 'published')->count(), 'published demo courses');
        $this->assertGreaterThanOrEqual(8, ExamTest::where('slug', 'like', 'demo-%')
            ->where('status', 'published')->whereNotNull('published_version_id')->count(), 'published demo tests');
        $this->assertGreaterThanOrEqual(7, StudyMaterial::where('slug', 'like', 'demo-%')
            ->where('status', 'published')->count(), 'published demo materials');
        $this->assertGreaterThanOrEqual(6, Notice::where('slug', 'like', 'demo-%')
            ->where('status', 'published')->where('audience', 'all')->count(), 'published demo notices');
        $this->assertGreaterThanOrEqual(5, Examination::where('slug', 'like', 'demo-%')
            ->where('is_active', true)->count(), 'active demo examinations');
        $this->assertSame(15, Question::where('code', 'like', 'DEMO-Q%')
            ->where('status', 'published')->count(), 'published demo questions Q1-Q15');
        $this->assertGreaterThanOrEqual(3, Article::where('type', 'blog')
            ->where('status', 'published')->count(), 'demo blog articles');
        $this->assertGreaterThanOrEqual(3, Article::where('type', 'current_affairs')
            ->where('status', 'published')->count(), 'demo current affairs');
        $this->assertGreaterThanOrEqual(2, ProductPackage::where('slug', 'like', 'demo-%')
            ->where('status', 'published')->count(), 'published demo packages');
        $this->assertGreaterThanOrEqual(3, HomepageBanner::activeNow()->count(), 'active demo banners');

        // Live classes: >=5 upcoming incl. one live right now.
        $upcoming = LiveClass::whereIn('status', ['scheduled', 'live'])
            ->where('ends_at', '>=', now())->count();
        $this->assertGreaterThanOrEqual(5, $upcoming, 'upcoming/live demo classes');
        $liveNow = LiveClass::where('title_en', DemoAccounts::LIVE_NOW_TITLE)->firstOrFail();
        $this->assertTrue($liveNow->starts_at->lte(now()) && $liveNow->ends_at->gte(now()),
            'live-now class window contains now');
        $this->assertGreaterThanOrEqual(2, LiveClass::where('status', 'completed')
            ->whereNotNull('recording_url')->count(), 'recorded demo classes');

        // Extra demo teachers exist, verified/public, but panel unchanged.
        foreach (['teacher2@demo.parikshyamantra.local', 'teacher3@demo.parikshyamantra.local'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertTrue($user->hasRole(Roles::EXTERNAL_TEACHER), $email);
            $this->assertTrue($user->teacherProfile->isVerified(), $email);
            $this->assertTrue((bool) $user->teacherProfile->is_public, $email);
        }
        $panel = DemoAccounts::panelData();
        $this->assertCount(8, $panel['accounts'], 'login panel definitions unchanged');
        $panelEmails = array_column($panel['accounts'], 'email');
        $this->assertNotContains('teacher2@demo.parikshyamantra.local', $panelEmails);
        $this->assertNotContains('teacher3@demo.parikshyamantra.local', $panelEmails);

        // Demo student enrolled in Loksewa + GK foundation courses.
        $student = User::where('email', 'student@demo.parikshyamantra.local')->firstOrFail();
        foreach ([DemoAccounts::RICH_COURSE_SLUG, 'demo-gk-iq-foundation-course'] as $slug) {
            $course = Course::where('slug', $slug)->firstOrFail();
            $this->assertDatabaseHas('enrollments', [
                'user_id' => $student->id, 'course_id' => $course->id, 'status' => 'active',
            ]);
            $this->assertGreaterThanOrEqual(2, $course->publishedSections()->count(), $slug.' sections');
            $this->assertGreaterThanOrEqual(4, $course->publishedLessons()->count(), $slug.' lessons');
        }

        // Previous-year flag + paid/free mix sanity.
        $previousYear = ExamTest::where('slug', 'demo-previous-year-questions-test')->firstOrFail();
        $this->assertTrue((bool) $previousYear->is_previous_year);
        $this->assertSame('paid', $previousYear->access_type);
        $this->assertSame('published', $previousYear->status);
    }
}
