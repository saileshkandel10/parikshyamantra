<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    public function test_homepage_renders_public_home_with_brand(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('ParikshyaMantra')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Home')
                ->where('app.name', 'ParikshyaMantra')
                ->where('auth.user', null));
    }

    public function test_about_page_renders(): void
    {
        $this->get('/about')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/About')); // CMS page when seeded; static fallback otherwise
    }

    public function test_dashboard_portals_redirect_guests_to_login(): void
    {
        foreach (['/admin', '/student', '/teacher', '/institution'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_auth_pages_render_for_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));
    }

    public function test_named_routes_exist_for_each_area(): void
    {
        $this->assertSame(url('/'), route('public.home'));
        $this->assertSame(url('/about'), route('public.about'));
        $this->assertSame(url('/admin'), route('admin.dashboard'));
        $this->assertSame(url('/student'), route('student.dashboard'));
        $this->assertSame(url('/teacher'), route('teacher.dashboard'));
        $this->assertSame(url('/institution'), route('institution.dashboard'));
    }

    public function test_unknown_url_returns_404(): void
    {
        $this->get('/this-page-does-not-exist')->assertNotFound();
    }

    public function test_branded_error_page_is_used_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Error')
                ->where('status', 404));
    }

    public function test_api_health_returns_ok_json(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'app' => 'ParikshyaMantra',
            ]);
    }

    public function test_api_user_requires_sanctum_authentication(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }
}
