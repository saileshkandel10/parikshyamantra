<?php

namespace Tests\Feature\Directory;

use App\Domain\Identity\Roles;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\Subject;
use App\Models\SyllabusVersion;
use App\Models\Topic;
use Database\Seeders\ExaminationCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DirectoryCrudTest extends TestCase
{
    use RefreshDatabase;

    /** Valid create payloads for every module. @return array<string, array<string, mixed>> */
    private function payloads(): array
    {
        $category = ExaminationCategory::factory()->create();
        $examination = Examination::factory()->create();
        $subject = Subject::factory()->create();
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);
        $version = SyllabusVersion::factory()->create();

        return [
            'categories' => ['name_en' => 'New Category', 'name_ne' => 'नयाँ वर्ग', 'slug' => 'new-category', 'is_active' => 1, 'sort_order' => 5],
            'exam-organizations' => ['name_en' => 'Test Commission', 'name_ne' => 'परीक्षण आयोग', 'slug' => 'test-commission', 'type' => 'government', 'is_active' => 1],
            'examinations' => ['examination_category_id' => $category->id, 'name_en' => 'Test Examination', 'name_ne' => 'परीक्षण परीक्षा', 'slug' => 'test-examination', 'code' => 'TST-1', 'mode' => 'offline', 'is_active' => 1],
            'exam-levels' => ['examination_id' => $examination->id, 'type' => 'position', 'name_en' => 'Officer', 'name_ne' => 'अधिकृत', 'slug' => 'officer', 'is_active' => 1],
            'syllabus-versions' => ['examination_id' => $examination->id, 'title_en' => 'Officer Syllabus', 'title_ne' => 'अधिकृत पाठ्यक्रम', 'version_label' => '2081', 'status' => 'draft', 'is_active' => 1],
            'subjects' => ['name_en' => 'General Knowledge', 'name_ne' => 'सामान्य ज्ञान', 'slug' => 'general-knowledge', 'code' => 'GK', 'is_active' => 1],
            'topics' => ['subject_id' => $subject->id, 'name_en' => 'Geography of Nepal', 'name_ne' => 'नेपालको भूगोल', 'slug' => 'geography-of-nepal', 'is_active' => 1],
            'subtopics' => ['topic_id' => $topic->id, 'name_en' => 'Rivers', 'name_ne' => 'नदीहरू', 'slug' => 'rivers', 'is_active' => 1],
            'syllabus-items' => ['syllabus_version_id' => $version->id, 'title_en' => 'Constitution', 'title_ne' => 'संविधान', 'marks' => 10, 'is_active' => 1],
            'references' => ['referenceable_type' => 'examination', 'referenceable_id' => $examination->id, 'title_en' => 'Official Notice', 'title_ne' => 'आधिकारिक सूचना', 'type' => 'official_notice', 'url' => 'https://example.com/notice', 'is_active' => 1],
        ];
    }

    public function test_every_module_supports_create_update_soft_delete_and_restore(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);

        foreach ($this->payloads() as $module => $payload) {
            $response = $this->actingAs($manager)
                ->post(route("admin.{$module}.store"), $payload);
            $response->assertSessionHasNoErrors();
            $response->assertRedirect();

            $id = (int) basename($response->headers->get('Location'));
            $this->assertGreaterThan(0, $id, "{$module} create redirect");

            // Show + edit pages render.
            $this->actingAs($manager)->get(route("admin.{$module}.show", $id))->assertOk();
            $this->actingAs($manager)->get(route("admin.{$module}.edit", $id))->assertOk();

            // Update the English title/name.
            $titleField = array_key_exists('title_en', $payload) ? 'title_en' : 'name_en';
            $this->actingAs($manager)
                ->put(route("admin.{$module}.update", $id), [...$payload, $titleField => 'Updated Title'])
                ->assertSessionHasNoErrors();

            // Soft delete then restore.
            $this->actingAs($manager)->delete(route("admin.{$module}.destroy", $id))->assertRedirect();
            $this->actingAs($manager)->get(route("admin.{$module}.index", ['status' => 'trashed']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->has('items.data', 1));
            $this->actingAs($manager)->post(route("admin.{$module}.restore", $id))->assertRedirect();
            $this->actingAs($manager)->get(route("admin.{$module}.index", ['status' => 'trashed']))
                ->assertInertia(fn (Assert $page) => $page->has('items.data', 0));

            $this->assertTrue(
                AuditLog::where('action', "directory.{$module}.created")->exists(),
                "audit log for {$module} create"
            );
            $this->assertTrue(
                AuditLog::where('action', "directory.{$module}.deleted")->exists(),
                "audit log for {$module} delete"
            );
        }
    }

    public function test_category_seeder_is_idempotent_and_admin_can_add_categories(): void
    {
        (new ExaminationCategorySeeder)->run();
        (new ExaminationCategorySeeder)->run();

        $this->assertSame(10, ExaminationCategory::count());
        $this->assertDatabaseHas('examination_categories', [
            'slug' => 'government-loksewa', 'name_ne' => 'सरकारी तथा लोकसेवा',
        ]);
        // Only categories seeded — nothing invented.
        $this->assertSame(0, Examination::count());
        $this->assertSame(0, Subject::count());

        $admin = $this->makeUser(Roles::ADMIN);
        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name_en' => 'Agriculture', 'name_ne' => 'कृषि', 'slug' => 'agriculture', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('examination_categories', ['slug' => 'agriculture']);
    }

    public function test_category_parent_cycle_and_self_parent_are_rejected(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $parent = ExaminationCategory::factory()->create();
        $child = ExaminationCategory::factory()->create(['parent_id' => $parent->id]);

        $base = ['name_en' => $parent->name_en, 'name_ne' => $parent->name_ne, 'slug' => $parent->slug, 'is_active' => 1];

        $this->actingAs($manager)
            ->put(route('admin.categories.update', $parent->id), [...$base, 'parent_id' => $child->id])
            ->assertSessionHasErrors('parent_id');

        $this->actingAs($manager)
            ->put(route('admin.categories.update', $parent->id), [...$base, 'parent_id' => $parent->id])
            ->assertSessionHasErrors('parent_id');
    }

    public function test_validation_slug_format_uniqueness_and_bilingual_names(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        ExaminationCategory::factory()->create(['slug' => 'taken-slug']);

        $this->actingAs($manager)->post(route('admin.categories.store'), [
            'name_en' => 'Bad Slug', 'name_ne' => 'खराब', 'slug' => 'Bad Slug!', 'is_active' => 1,
        ])->assertSessionHasErrors('slug');

        $this->actingAs($manager)->post(route('admin.categories.store'), [
            'name_en' => 'Duplicate', 'name_ne' => 'नक्कल', 'slug' => 'taken-slug', 'is_active' => 1,
        ])->assertSessionHasErrors('slug');

        $this->actingAs($manager)->post(route('admin.categories.store'), [
            'name_en' => 'No Nepali', 'slug' => 'no-nepali', 'is_active' => 1,
        ])->assertSessionHasErrors('name_ne');
    }

    public function test_bulk_actions_and_status_toggle(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $a = Subject::factory()->create(['is_active' => true]);
        $b = Subject::factory()->create(['is_active' => true]);
        $ids = [$a->id, $b->id];

        $this->actingAs($manager)->post(route('admin.subjects.bulk'), ['action' => 'deactivate', 'ids' => $ids])
            ->assertRedirect();
        $this->assertFalse($a->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_active);

        $this->actingAs($manager)->post(route('admin.subjects.bulk'), ['action' => 'activate', 'ids' => $ids]);
        $this->assertTrue($a->fresh()->is_active);

        $this->actingAs($manager)->post(route('admin.subjects.toggle', $a->id));
        $this->assertFalse($a->fresh()->is_active);

        $this->actingAs($manager)->post(route('admin.subjects.bulk'), ['action' => 'delete', 'ids' => $ids]);
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->actingAs($manager)->post(route('admin.subjects.bulk'), ['action' => 'restore', 'ids' => $ids]);
        $this->assertNotSoftDeleted($a->fresh());

        $this->assertTrue(AuditLog::where('action', 'directory.subjects.bulk-delete')->exists());
        $this->assertTrue(AuditLog::where('action', 'directory.subjects.status-changed')->exists());
    }

    public function test_search_filter_and_pagination(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        Subject::factory()->count(20)->create();
        Subject::factory()->create(['name_en' => 'Unique Findable Subject', 'slug' => 'unique-findable']);
        Subject::factory()->inactive()->create(['name_en' => 'Hidden Subject', 'slug' => 'hidden-subject']);

        $this->actingAs($manager)->get(route('admin.subjects.index'))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 15)->where('items.total', 22));

        $this->actingAs($manager)->get(route('admin.subjects.index', ['search' => 'Findable']))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)
                ->where('items.data.0.title_en', 'Unique Findable Subject'));

        $this->actingAs($manager)->get(route('admin.subjects.index', ['status' => 'inactive']))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)
                ->where('items.data.0.title_en', 'Hidden Subject'));
    }

    public function test_force_delete_super_admin_only_and_blocked_by_children(): void
    {
        $superAdmin = $this->makeUser(Roles::SUPER_ADMIN);
        $admin = $this->makeUser(Roles::ADMIN);
        $category = ExaminationCategory::factory()->create();
        Examination::factory()->create(['examination_category_id' => $category->id]);
        $leaf = Subject::factory()->create();

        // Admin holds directory.delete but force delete is Super-Admin-only.
        $this->actingAs($admin)->delete(route('admin.subjects.force-destroy', $leaf->id))->assertForbidden();

        // Blocked while children reference it.
        $this->actingAs($superAdmin)->delete(route('admin.categories.force-destroy', $category->id))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('examination_categories', ['id' => $category->id]);

        // Leaf record force-deletes.
        $this->actingAs($superAdmin)->delete(route('admin.subjects.force-destroy', $leaf->id))->assertRedirect();
        $this->assertDatabaseMissing('subjects', ['id' => $leaf->id]);
        $this->assertTrue(AuditLog::where('action', 'directory.subjects.force-deleted')->exists());
    }
}
