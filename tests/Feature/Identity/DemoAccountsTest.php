<?php

namespace Tests\Feature\Identity;

use App\Domain\Examination\AttemptService;
use App\Domain\Identity\DemoAccounts;
use App\Domain\Identity\Roles;
use App\Models\Course;
use App\Models\ExamTest;
use App\Models\Organization;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function enableDemo(): void
    {
        config([
            'identity.demo.enabled' => true,
            'identity.demo.password' => 'Demo@Test2026!',
        ]);
    }

    public function test_disabled_by_default_creates_nothing_and_no_panel(): void
    {
        $this->seedRoles();
        config(['identity.demo.enabled' => false, 'identity.demo.password' => 'Demo@Test2026!']);

        $this->assertFalse(app(DemoAccounts::class)->ensure(force: true));
        $this->assertNull(DemoAccounts::panelData());
        $this->assertDatabaseCount('users', 0);

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('demo_accounts', null));
    }

    public function test_enabled_creates_accounts_roles_org_and_content_idempotently(): void
    {
        $this->seedRoles();
        $this->enableDemo();

        $this->assertTrue(app(DemoAccounts::class)->ensure(force: true));
        $this->assertTrue(app(DemoAccounts::class)->ensure(force: true)); // idempotent

        $this->assertDatabaseCount('users', 10); // 8 panel + 2 rich-content teachers
        foreach (DemoAccounts::definitions() as $def) {
            $user = User::where('email', $def['email'])->firstOrFail();
            $this->assertEqualsCanonicalizing($def['roles'], $user->getRoleNames()->all(), $def['email']);
            $this->assertNotNull($user->email_verified_at);
            $this->assertSame('active', $user->status);
            if ($def['email'] !== 'superadmin@demo.parikshyamantra.local') {
                $this->assertFalse($user->hasRole(Roles::SUPER_ADMIN));
                $this->assertFalse($user->hasRole(Roles::ADMIN));
            }
        }

        $manager = User::where('email', 'manager@demo.parikshyamantra.local')->firstOrFail();
        $this->assertTrue($manager->hasRole(Roles::ACADEMIC_MANAGER));
        $this->assertFalse($manager->hasRole(Roles::SUPER_ADMIN));

        $teacher = User::where('email', 'teacher@demo.parikshyamantra.local')->firstOrFail();
        $this->assertTrue($teacher->teacherProfile->isVerified());

        $institution = User::where('email', 'institution@demo.parikshyamantra.local')->firstOrFail();
        $org = Organization::where('slug', DemoAccounts::ORG_SLUG)->firstOrFail();
        $this->assertSame('Demo Institute', $org->name);
        $this->assertTrue($institution->belongsToOrganization($org->id));

        $course = Course::where('slug', DemoAccounts::COURSE_SLUG)->firstOrFail();
        $this->assertSame('published', $course->status);
        $this->assertSame('free', $course->access_type);
        $this->assertSame(2, $course->publishedLessons()->count());
        $student = User::where('email', 'student@demo.parikshyamantra.local')->firstOrFail();
        $this->assertDatabaseHas('enrollments', [
            'user_id' => $student->id, 'course_id' => $course->id, 'status' => 'active',
        ]);

        $test = ExamTest::where('slug', DemoAccounts::TEST_SLUG)->firstOrFail();
        $this->assertSame('published', $test->status);
        $this->assertSame('practice', $test->test_type);
        $this->assertNotNull($test->published_version_id);
        $this->assertSame(15, Question::where('code', 'like', 'DEMO-Q%')->where('status', 'published')->count());
        $this->assertDatabaseCount('exam_tests', 8); // practice + paid mock + 6 rich demo tests
        $this->assertDatabaseHas('product_packages', ['slug' => 'demo-test-package', 'status' => 'published']);
        $this->assertDatabaseHas('coupons', ['code' => 'DEMO10', 'is_active' => 1]);
        $this->assertDatabaseCount('courses', 7); // getting-started + 6 rich demo courses
    }

    public function test_demo_student_can_attempt_demo_test_and_login_panel_shows(): void
    {
        $this->seedRoles();
        $this->enableDemo();
        app(DemoAccounts::class)->ensure(force: true);

        $student = User::where('email', 'student@demo.parikshyamantra.local')->firstOrFail();
        $test = ExamTest::where('slug', DemoAccounts::TEST_SLUG)->firstOrFail();

        $attempt = app(AttemptService::class)->start($student, $test, Request::create('/'));
        $this->assertSame('in_progress', $attempt->status);
        $this->assertSame(3, $attempt->questions()->count());

        // Login page panel data present when enabled.
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('demo_accounts.password', 'Demo@Test2026!')
                ->has('demo_accounts.accounts', 8)
                ->where('demo_accounts.accounts.0.email', 'superadmin@demo.parikshyamantra.local')
                ->where('demo_accounts.accounts.1.email', 'student@demo.parikshyamantra.local'));

        // Demo login works with the shared password.
        $this->post(route('login'), [
            'email' => 'student@demo.parikshyamantra.local',
            'password' => 'Demo@Test2026!',
        ])->assertRedirect();
        $this->assertAuthenticatedAs($student);
    }
}
