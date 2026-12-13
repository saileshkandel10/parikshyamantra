<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Roles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortalAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Portal URL => roles allowed in. */
    private function portalMatrix(): array
    {
        return [
            '/admin' => Roles::adminPortal(),
            '/teacher' => Roles::teacherPortal(),
            '/student' => [Roles::STUDENT],
            '/institution' => Roles::institutionPortal(),
        ];
    }

    public function test_guest_is_redirected_from_every_portal(): void
    {
        foreach (array_keys($this->portalMatrix()) as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        // Admin sub-sections and account pages too.
        foreach (['/admin/users', '/admin/roles', '/profile', '/applications/teacher'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_every_role_portal_combination(): void
    {
        $this->seedRoles();

        foreach (Roles::all() as $role) {
            $user = User::factory()->withRoles($role)->create();

            foreach ($this->portalMatrix() as $url => $allowedRoles) {
                $response = $this->actingAs($user)->get($url);

                if (in_array($role, $allowedRoles, true)) {
                    $response->assertOk();
                } else {
                    $response->assertForbidden();
                }
            }
        }
    }

    public function test_multi_role_user_accesses_multiple_portals(): void
    {
        $user = $this->makeUser(Roles::STUDENT, Roles::EXTERNAL_TEACHER, Roles::INSTITUTION_STAFF);

        $this->actingAs($user)->get('/student')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Student/Dashboard'));
        $this->actingAs($user)->get('/teacher')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Teacher/Dashboard'));
        $this->actingAs($user)->get('/institution')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Institution/Dashboard'));
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_post_login_redirect_priority(): void
    {
        $cases = [
            [[Roles::STUDENT, Roles::EXTERNAL_TEACHER], route('teacher.dashboard')],
            [[Roles::EXTERNAL_TEACHER, Roles::INSTITUTION_ADMIN], route('institution.dashboard')],
            [[Roles::INSTITUTION_OWNER, Roles::ADMIN], route('admin.dashboard')],
            [[Roles::STUDENT], route('student.dashboard')],
            [[Roles::QUESTION_REVIEWER], route('admin.dashboard')],
        ];

        foreach ($cases as [$roles, $expected]) {
            $user = $this->makeUser(...$roles);

            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect($expected);

            $this->post('/logout');
        }
    }

    public function test_user_without_roles_lands_on_profile(): void
    {
        $this->seedRoles();
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('profile.show'));

        $this->actingAs($user)->get('/profile')->assertOk();
        $this->actingAs($user)->get('/student')->assertForbidden();
    }

    public function test_admin_sections_are_permission_gated(): void
    {
        // Question Reviewer enters /admin but has no user/role permissions.
        $reviewer = $this->makeUser(Roles::QUESTION_REVIEWER);
        $this->actingAs($reviewer)->get('/admin')->assertOk();
        $this->actingAs($reviewer)->get('/admin/users')->assertForbidden();
        $this->actingAs($reviewer)->get('/admin/roles')->assertForbidden();
        $this->actingAs($reviewer)->get('/admin/audit-logs')->assertForbidden();

        // Accountant can view users/organizations but not review applications.
        $accountant = $this->makeUser(Roles::ACCOUNTANT);
        $this->actingAs($accountant)->get('/admin/users')->assertOk();
        $this->actingAs($accountant)->get('/admin/organizations')->assertOk();
        $this->actingAs($accountant)->get('/admin/teacher-applications')->assertForbidden();
    }

    public function test_shared_props_include_roles_permissions_and_portals(): void
    {
        $user = $this->makeUser(Roles::STUDENT, Roles::EXTERNAL_TEACHER);

        $this->actingAs($user)->get('/student')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', $user->email)
                ->where('auth.user.roles', [Roles::STUDENT, Roles::EXTERNAL_TEACHER])
                ->has('auth.user.permissions')
                ->has('auth.user.portals', 2));
    }
}
