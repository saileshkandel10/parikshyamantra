<?php
namespace Tests\Feature\Content;

use App\Domain\Communication\NotificationDispatcher;
use App\Domain\Communication\Sms\SmsManager;
use App\Domain\Content\ContentWorkflowService;
use App\Domain\Content\HtmlSanitizer;
use App\Domain\Identity\Roles;
use App\Mail\BrandedMail;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\CmsPage;
use App\Models\ContentRevision;
use App\Models\EmailLog;
use App\Models\HomepageBanner;
use App\Models\NavigationMenu;
use App\Models\NavigationMenuItem;
use App\Models\Notice;
use App\Models\NotificationPreference;
use App\Models\Organization;
use App\Models\ResourceCategory;
use App\Models\SmsLog;
use App\Models\StudyMaterial;
use App\Models\User;
use App\Models\UserMaterialAccess;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContentCommunicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function publishedArticle(array $attrs = []): Article
    {
        return Article::create(array_merge([
            'type' => 'blog', 'slug' => 'a-'.uniqid(), 'title_en' => 'Article '.uniqid(),
            'body_en' => '<p>Body</p>', 'status' => 'published',
            'publish_at' => now()->subHour(), 'published_at' => now()->subHour(),
        ], $attrs));
    }

    public function test_workflow_transitions_self_approve_and_revisions(): void
    {
        $editor = $this->makeUser(Roles::CONTENT_EDITOR);
        $manager = $this->makeUser(Roles::ACADEMIC_MANAGER);
        $super = $this->makeUser(Roles::SUPER_ADMIN);
        $wf = app(ContentWorkflowService::class);

        $page = CmsPage::create(['slug' => 'wf', 'title_en' => 'WF', 'status' => 'draft', 'author_id' => $editor->id]);
        $wf->record($page, 'created', $editor);
        $wf->transition($editor, $page, 'submit');
        $this->assertSame('submitted', $page->fresh()->status);
        // Editor cannot approve (no review permission, and own content).
        try { $wf->transition($editor, $page->fresh(), 'approve'); $this->fail('self approve allowed'); }
        catch (\Throwable $e) { $this->assertContains($e->getCode() ?: 403, [403, 0]); }
        // Manager who authored cannot self-approve either.
        $own = CmsPage::create(['slug' => 'own', 'title_en' => 'Own', 'status' => 'submitted', 'author_id' => $manager->id]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        try { $wf->transition($manager, $own, 'approve'); } catch (\Throwable $e) {
            // Super Admin CAN self-approve.
            $superPage = CmsPage::create(['slug' => 'sp', 'title_en' => 'SP', 'status' => 'submitted', 'author_id' => $super->id]);
            $wf->transition($super, $superPage, 'approve');
            $this->assertSame('approved', $superPage->fresh()->status);
            // Correction requires comment + revisions recorded.
            $wf->transition($manager, $page->fresh(), 'correction', 'Fix intro');
            $this->assertSame('correction', $page->fresh()->status);
            $this->assertSame('Fix intro', $page->fresh()->review_comment);
            $this->assertGreaterThanOrEqual(3, ContentRevision::where('content_type', 'CmsPage')
                ->where('content_id', $page->id)->count());
            $this->assertDatabaseHas('audit_logs', ['action' => 'content.correction']);
            throw $e;
        }
    }

    public function test_scheduled_visibility_expiry_and_command(): void
    {
        $manager = $this->makeUser(Roles::ACADEMIC_MANAGER);
        $super = $this->makeUser(Roles::SUPER_ADMIN);
        $future = $this->publishedArticle(['slug' => 'future', 'publish_at' => now()->addDay()]);
        $expired = $this->publishedArticle(['slug' => 'expired', 'expires_at' => now()->subHour()]);
        $this->get('/blog/future')->assertNotFound();
        $this->get('/blog/expired')->assertNotFound();
        $due = Article::create(['type' => 'blog', 'slug' => 'due', 'title_en' => 'Due',
            'status' => 'approved', 'author_id' => $manager->id, 'publish_at' => now()->subMinute()]);
        $notDue = Article::create(['type' => 'blog', 'slug' => 'not-due', 'title_en' => 'NotDue',
            'status' => 'approved', 'author_id' => $manager->id, 'publish_at' => now()->addDay()]);
        $this->artisan('content:publish-scheduled')->assertSuccessful();
        $this->assertSame('published', $due->fresh()->status);
        $this->assertSame('approved', $notDue->fresh()->status);
        $this->get('/blog/due')->assertOk();
    }

    public function test_cms_page_sanitize_seed_and_slug_redirect(): void
    {
        (new ContentSeeder)->run();
        $this->get('/page/about')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Page')->where('page.slug', 'about'));
        $this->get('/about')->assertOk();
        $this->assertSame('<p>Hi</p><a href="#">x</a>',
            HtmlSanitizer::clean('<p onclick="evil()">Hi</p><script>alert(1)</script><a href="javascript:evil()">x</a>'));
        $admin = $this->makeUser(Roles::ADMIN);
        $page = CmsPage::where('slug', 'faq')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.content.update', ['pages', $page->id]), [
            'title_en' => 'FAQ', 'slug' => 'help-faq', 'body_en' => '<p>Help</p>',
        ])->assertSessionHasNoErrors();
        $this->get('/page/faq')->assertRedirect('/page/help-faq')->assertStatus(301);
    }

    public function test_navigation_fallback_db_menus_and_url_validation(): void
    {
        // Fallback when no menus seeded.
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('navigation.header.0.label_en', 'Home'));
        (new ContentSeeder)->run();
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('navigation.header.1.label_en', 'Examinations')
            ->where('navigation.footer.0.url', '/page/about'));
        // Guest sees Login, auth user does not (visibility).
        $header = collect($this->get('/')->viewData('page')['props']['navigation']['header']);
        $this->assertTrue($header->contains('label_en', 'Login'));
        $student = $this->makeUser(Roles::STUDENT);
        $headerAuth = collect($this->actingAs($student)->get('/')->viewData('page')['props']['navigation']['header']);
        $this->assertFalse($headerAuth->contains('label_en', 'Login'));
        $this->assertTrue($headerAuth->contains('label_en', 'Courses'));
        // javascript: URL rejected.
        $admin = $this->makeUser(Roles::ADMIN);
        $menu = NavigationMenu::where('location', 'header')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.content.menus.items.store'), [
            'navigation_menu_id' => $menu->id, 'label_en' => 'Evil', 'url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('url');
        // Reorder up/down.
        $items = NavigationMenuItem::where('navigation_menu_id', $menu->id)->orderBy('sort_order')->get();
        $this->actingAs($admin)->post(route('admin.content.menus.items.move', $items[1]->id), ['direction' => 'up']);
        $this->assertLessThan($items[0]->fresh()->sort_order, $items[1]->fresh()->sort_order);
    }

    public function test_banner_slider_active_window_and_fallback(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('banners', []));
        HomepageBanner::create(['title_en' => 'Live Banner', 'status' => 'published', 'is_active' => true, 'sort_order' => 1]);
        HomepageBanner::create(['title_en' => 'Draft Banner', 'status' => 'draft', 'is_active' => true]);
        HomepageBanner::create(['title_en' => 'Ended Banner', 'status' => 'published', 'is_active' => true, 'ends_at' => now()->subHour()]);
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('banners', 1)->where('banners.0.title_en', 'Live Banner'));
    }

    public function test_blog_and_current_affairs_filters(): void
    {
        $cat = ArticleCategory::create(['name_en' => 'Tips', 'slug' => 'tips', 'is_active' => true]);
        $this->publishedArticle(['slug' => 'b1', 'title_en' => 'Alpha Tips', 'article_category_id' => $cat->id, 'tags' => ['loksewa']]);
        $this->publishedArticle(['slug' => 'b2', 'title_en' => 'Beta', 'tags' => ['banking']]);
        $this->publishedArticle(['slug' => 'ca1', 'type' => 'current_affairs', 'title_en' => 'CA Jan', 'affairs_date' => '2026-01-15']);
        $this->publishedArticle(['slug' => 'ca2', 'type' => 'current_affairs', 'title_en' => 'CA Feb', 'affairs_date' => '2026-02-15']);
        $this->get('/blog?search=Alpha')->assertInertia(fn (Assert $p) => $p->has('articles.data', 1));
        $this->get('/blog?category=tips')->assertInertia(fn (Assert $p) => $p->has('articles.data', 1));
        $this->get('/blog?tag=banking')->assertInertia(fn (Assert $p) => $p->has('articles.data', 1)->where('articles.data.0.slug', 'b2'));
        $this->get('/current-affairs?month=2026-01')->assertInertia(fn (Assert $p) => $p
            ->has('articles.data', 1)->where('articles.data.0.slug', 'ca1'));
        $this->get('/blog/b1')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('jsonLd.@type', 'Article')->has('share.facebook'));
        $this->assertSame(1, Article::where('slug', 'b1')->value('views'));
    }

    public function test_notice_audience_org_isolation_and_attachment(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('notices/secret.pdf', 'PDF');
        $mk = fn (array $a) => Notice::create(array_merge([
            'slug' => 'n-'.uniqid(), 'title_en' => 'Notice', 'body_en' => '<p>x</p>',
            'type' => 'notice', 'status' => 'published', 'publish_at' => now()->subHour(),
            'published_at' => now()->subHour()], $a));
        $public = $mk(['slug' => 'public-n', 'audience' => 'all']);
        $students = $mk(['slug' => 'student-n', 'audience' => 'students',
            'attachment_path' => 'notices/secret.pdf', 'attachment_name' => 'secret.pdf']);
        $owner = $this->makeUser(Roles::INSTITUTION_OWNER);
        $org = Organization::create(['name' => 'Org A', 'slug' => 'org-a', 'type' => 'institution',
            'status' => 'active', 'owner_user_id' => $owner->id]);
        $orgNotice = $mk(['slug' => 'org-n', 'audience' => 'organization', 'organization_id' => $org->id]);
        $member = $this->makeUser(Roles::STUDENT);
        $org->members()->attach($member->id, ['membership_role' => 'student', 'status' => 'active']);
        $outsider = $this->makeUser(Roles::STUDENT);

        $this->get('/notices')->assertInertia(fn (Assert $p) => $p->has('notices.data', 1));
        $this->get('/notices/student-n')->assertNotFound();
        $this->actingAs($outsider)->get('/notices/student-n')->assertOk();
        $this->actingAs($outsider)->get('/notices/org-n')->assertForbidden();
        $this->actingAs($member)->get('/notices/org-n')->assertOk();
        auth()->logout();
        $this->get('/notices/student-n/attachment')->assertForbidden();
        $this->actingAs($outsider)->get('/notices/student-n/attachment')->assertOk();
        // Payload never contains attachment_path.
        $props = $this->actingAs($outsider)->get('/notices/student-n')->viewData('page')['props'];
        $this->assertStringNotContainsString('attachment_path', json_encode($props));
        $this->assertStringNotContainsString('notices/secret.pdf', json_encode($props));
    }

    public function test_paid_resource_access_payload_and_signed_url(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('materials/paid.pdf', '%PDF-paid');
        Storage::disk('private')->put('materials/free.pdf', '%PDF-free');
        $paid = StudyMaterial::create(['title_en' => 'Paid Notes', 'title_ne' => 'शुल्क', 'slug' => 'paid-notes',
            'material_type' => 'pdf', 'file_path' => 'materials/paid.pdf', 'access' => 'paid',
            'access_level' => 'paid', 'price' => 500, 'status' => 'published',
            'publish_at' => now()->subHour(), 'published_at' => now()->subHour()]);
        $free = StudyMaterial::create(['title_en' => 'Free Notes', 'title_ne' => 'निःशुल्क', 'slug' => 'free-notes',
            'material_type' => 'pdf', 'file_path' => 'materials/free.pdf', 'access' => 'free',
            'access_level' => 'free', 'status' => 'published',
            'publish_at' => now()->subHour(), 'published_at' => now()->subHour()]);
        $student = $this->makeUser(Roles::STUDENT);

        $this->get("/resources/{$paid->id}/download")->assertForbidden();
        $this->actingAs($student)->get("/resources/{$paid->id}/download")->assertForbidden();
        $this->get("/resources/{$free->id}/download")->assertOk();
        $this->get("/resources/{$free->id}/view")->assertOk();
        // Catalogue payload has no file_path / storage URL.
        $props = $this->get('/resources')->viewData('page')['props'];
        $json = json_encode($props);
        $this->assertStringNotContainsString('file_path', $json);
        $this->assertStringNotContainsString('materials/paid.pdf', $json);
        $this->assertStringNotContainsString('/storage/', $json);
        // Grant unlocks.
        UserMaterialAccess::create(['user_id' => $student->id, 'study_material_id' => $paid->id]);
        $this->actingAs($student)->get("/resources/{$paid->id}/download")->assertOk();
        // Signed URL works, expired/tampered fails.
        $signed = URL::temporarySignedRoute('resources.download.signed', now()->addMinutes(15), ['material' => $paid->id]);
        $this->get($signed)->assertOk();
        $expired = URL::temporarySignedRoute('resources.download.signed', now()->subMinute(), ['material' => $paid->id]);
        $this->get($expired)->assertForbidden();
        $this->get("/resources/{$paid->id}/signed-download")->assertForbidden();
    }

    public function test_registered_and_enrolled_resource_access(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('materials/reg.pdf', 'PDF');
        $reg = StudyMaterial::create(['title_en' => 'Reg', 'title_ne' => 'दर्ता', 'slug' => 'reg-notes',
            'material_type' => 'pdf', 'file_path' => 'materials/reg.pdf', 'access' => 'free',
            'access_level' => 'registered', 'status' => 'published', 'published_at' => now()]);
        $this->get("/resources/{$reg->id}/download")->assertForbidden();
        $this->actingAs($this->makeUser(Roles::STUDENT))->get("/resources/{$reg->id}/download")->assertOk();
    }

    public function test_seo_sitemap_robots_and_redirect(): void
    {
        (new ContentSeeder)->run();
        $this->publishedArticle(['slug' => 'seo-post', 'meta_title_en' => 'SEO Title', 'excerpt_en' => 'Desc']);
        $this->publishedArticle(['slug' => 'hidden-post', 'robots' => 'noindex,follow']);
        Article::create(['type' => 'blog', 'slug' => 'draft-post', 'title_en' => 'Draft', 'status' => 'draft']);
        $this->get('/blog/seo-post')->assertInertia(fn (Assert $p) => $p
            ->where('seo.title', 'SEO Title')->where('seo.robots', 'index,follow'));
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/blog/seo-post', $sitemap);
        $this->assertStringContainsString('/page/about', $sitemap);
        $this->assertStringNotContainsString('hidden-post', $sitemap);
        $this->assertStringNotContainsString('draft-post', $sitemap);
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap:');
        // Article slug change -> 301.
        $admin = $this->makeUser(Roles::ADMIN);
        $a = Article::where('slug', 'seo-post')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.content.update', ['articles', $a->id]), [
            'type' => 'blog', 'title_en' => $a->title_en, 'slug' => 'seo-post-new',
        ])->assertSessionHasNoErrors();
        $this->get('/blog/seo-post')->assertRedirect('/blog/seo-post-new')->assertStatus(301);
    }

    public function test_email_queued_and_preference_blocks_email_not_in_app(): void
    {
        Mail::fake();
        $student = $this->makeUser(Roles::STUDENT);
        NotificationPreference::create(['user_id' => $student->id, 'category' => 'notices',
            'in_app' => true, 'email' => false, 'sms' => false]);
        $sent = app(NotificationDispatcher::class)->notify($student, 'notices', 'Hello', 'Message', '/notices');
        $this->assertTrue($sent['in_app']);
        $this->assertFalse($sent['email']);
        Mail::assertNothingQueued();
        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame('notices', $student->notifications()->first()->data['category']);
        // System always emails even if preference off.
        NotificationPreference::create(['user_id' => $student->id, 'category' => 'system',
            'in_app' => false, 'email' => false, 'sms' => false]);
        app(NotificationDispatcher::class)->send($student, 'system', null, BrandedMail::welcome($student->name));
        Mail::assertQueued(BrandedMail::class);
        $this->assertDatabaseHas('email_logs', ['template' => 'welcome', 'status' => 'queued']);
        $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, BrandedMail::welcome('x'));
    }

    public function test_sms_log_sparrow_aakash_and_disabled_fallback(): void
    {
        config(['communication.sms.driver' => 'log']);
        $res = app(SmsManager::class)->send('9841234567', 'hello');
        $this->assertTrue($res['ok']);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'log', 'status' => 'sent']);
        $log = SmsLog::latest('id')->first();
        $this->assertStringNotContainsString('9841234567', $log->to_masked);

        Http::fake(['api.sparrowsms.com/*' => Http::response('{"response_code":200}', 200),
                    'sms.aakashsms.com/*' => Http::response('{"error":false}', 200)]);
        config(['communication.sms.driver' => 'sparrow',
            'communication.sms.sparrow.token' => 'test-token', 'communication.sms.sparrow.from' => 'Demo']);
        $this->assertTrue(app(SmsManager::class)->send('+9779841234567', 'hi')['ok']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.sparrowsms.com/v2/sms/')
            && $req['from'] === 'Demo' && $req['text'] === 'hi');

        config(['communication.sms.driver' => 'aakash',
            'communication.sms.aakash.auth_token' => 'test-auth']);
        $this->assertTrue(app(SmsManager::class)->send('9841234567', 'hi2')['ok']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sms.aakashsms.com/sms/v3/send')
            && $req['text'] === 'hi2');

        // Selected driver without credentials falls back to log.
        config(['communication.sms.driver' => 'sparrow', 'communication.sms.sparrow.token' => null]);
        $this->assertSame('log', app(SmsManager::class)->driver()->provider());
        // Invalid number fails.
        $this->assertFalse(app(SmsManager::class)->send('12345', 'x')['ok']);
    }

    public function test_broadcast_segment_and_preferences(): void
    {
        Mail::fake();
        $s1 = $this->makeUser(Roles::STUDENT);
        $s2 = $this->makeUser(Roles::STUDENT);
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        NotificationPreference::create(['user_id' => $s2->id, 'category' => 'notices',
            'in_app' => false, 'email' => false, 'sms' => false]);
        $admin = $this->makeUser(Roles::ADMIN);
        $this->actingAs($admin)->post(route('admin.communication.broadcast'), [
            'segment_type' => 'role', 'segment_value' => Roles::STUDENT, 'category' => 'notices',
            'title' => 'Broadcast Hi', 'message' => 'For students', 'url' => '/notices',
            'channels' => ['in_app', 'email'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $s1->notifications()->count());
        $this->assertSame(0, $s2->notifications()->count()); // prefs respected
        $this->assertSame(0, $teacher->notifications()->count()); // segment respected
        $this->assertDatabaseHas('notification_broadcasts', ['title' => 'Broadcast Hi', 'status' => 'sent']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'communication.broadcast']);
    }

    public function test_admin_content_crud_and_editor_own_only(): void
    {
        $editor = $this->makeUser(Roles::CONTENT_EDITOR);
        $other = $this->makeUser(Roles::CONTENT_EDITOR);
        $manager = $this->makeUser(Roles::ACADEMIC_MANAGER);
        $this->actingAs($editor)->post(route('admin.content.store', 'articles'), [
            'type' => 'blog', 'title_en' => 'Editor Post', 'body_en' => '<p>x</p><script>bad</script>',
        ])->assertSessionHasNoErrors();
        $a = Article::where('title_en', 'Editor Post')->firstOrFail();
        $this->assertSame('draft', $a->status);
        $this->assertStringNotContainsString('script', $a->body_en);
        // Other editor cannot edit it; manager can review/publish after submit+approve by manager? author is editor.
        $this->actingAs($other)->get(route('admin.content.edit', ['articles', $a->id]))->assertForbidden();
        $this->actingAs($editor)->post(route('admin.content.transition', ['articles', $a->id]), ['action' => 'submit']);
        $this->actingAs($manager)->post(route('admin.content.transition', ['articles', $a->id]), ['action' => 'approve']);
        $this->actingAs($manager)->post(route('admin.content.transition', ['articles', $a->id]), ['action' => 'publish']);
        $this->assertSame('published', $a->fresh()->status);
        $this->get('/blog/'.$a->slug)->assertOk();
        // Student cannot reach admin content.
        $this->actingAs($this->makeUser(Roles::STUDENT))->get(route('admin.content.index', 'articles'))->assertForbidden();
    }

    public function test_communication_settings_and_test_actions(): void
    {
        Mail::fake();
        $admin = $this->makeUser(Roles::ADMIN);
        $this->actingAs($admin)->get(route('admin.communication'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Admin/Communication')->has('mail')->has('sms'));
        $this->actingAs($admin)->post(route('admin.communication.test-email'))->assertSessionHas('success');
        Mail::assertQueued(BrandedMail::class);
        // Test SMS requires own verified phone.
        $this->actingAs($admin)->post(route('admin.communication.test-sms'))->assertUnprocessable();
        $admin->forceFill(['phone' => '+9779841234567', 'phone_verified_at' => now()])->save();
        config(['communication.sms.driver' => 'log']);
        $this->actingAs($admin)->post(route('admin.communication.test-sms'))->assertSessionHas('success');
    }

    public function test_notification_centre_filter_and_preferences_ui(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        app(NotificationDispatcher::class)->notify($student, 'notices', 'N1', 'm', '/notices');
        app(NotificationDispatcher::class)->notify($student, 'results', 'R1', 'm', '/student/results');
        $this->actingAs($student)->get('/notifications?category=notices')
            ->assertInertia(fn (Assert $p) => $p->component('Notifications/Index')->has('notifications.data', 1));
        $this->actingAs($student)->put(route('profile.notification-preferences'), [
            'preferences' => ['notices' => ['in_app' => true, 'email' => false, 'sms' => true]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notification_preferences',
            ['user_id' => $student->id, 'category' => 'notices', 'email' => 0, 'sms' => 1]);
        $this->actingAs($student)->get('/profile')->assertInertia(fn (Assert $p) => $p->has('notificationPreferences.notices'));
    }

    public function test_resource_categories_and_catalogue_filters(): void
    {
        $cat = ResourceCategory::create(['name_en' => 'Notes', 'slug' => 'notes', 'is_active' => true]);
        StudyMaterial::create(['title_en' => 'Cat Notes', 'title_ne' => 'नोट', 'slug' => 'cat-notes',
            'material_type' => 'pdf', 'access' => 'free', 'access_level' => 'free',
            'resource_category_id' => $cat->id, 'status' => 'published', 'published_at' => now()]);
        StudyMaterial::create(['title_en' => 'Other', 'title_ne' => 'अन्य', 'slug' => 'other-notes',
            'material_type' => 'note', 'access' => 'paid', 'access_level' => 'paid',
            'status' => 'published', 'published_at' => now()]);
        $this->get('/resources?category=notes')->assertInertia(fn (Assert $p) => $p->has('materials.data', 1));
        $this->get('/resources?access_level=paid')->assertInertia(fn (Assert $p) => $p
            ->has('materials.data', 1)->where('materials.data.0.slug', 'other-notes'));
        $this->get('/resources/cat-notes')->assertOk();
    }
}
