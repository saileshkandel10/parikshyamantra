<?php

namespace Tests\Feature\Directory;

use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExaminationReference;
use App\Models\Subject;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_index_lists_active_categories_and_examinations_only(): void
    {
        $category = ExaminationCategory::factory()->create(['name_en' => 'Visible Category', 'slug' => 'visible-category']);
        ExaminationCategory::factory()->inactive()->create(['name_en' => 'Hidden Category', 'slug' => 'hidden-category']);
        Examination::factory()->create([
            'examination_category_id' => $category->id,
            'name_en' => 'Visible Examination', 'slug' => 'visible-examination',
        ]);
        Examination::factory()->inactive()->create([
            'examination_category_id' => $category->id,
            'name_en' => 'Hidden Examination', 'slug' => 'hidden-examination',
        ]);

        $this->get(route('public.examinations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Examinations/Index')
                ->has('categories', 1)
                ->where('categories.0.slug', 'visible-category')
                ->where('categories.0.examinations_count', 1)
                ->has('examinations.data', 1)
                ->where('examinations.data.0.slug', 'visible-examination'));

        // Search filters examinations.
        $this->get(route('public.examinations.index', ['search' => 'no-match-xyz']))
            ->assertInertia(fn (Assert $page) => $page->has('examinations.data', 0));
    }

    public function test_category_page_and_inactive_category_404(): void
    {
        $parent = ExaminationCategory::factory()->create(['slug' => 'parent-cat']);
        $child = ExaminationCategory::factory()->create(['slug' => 'child-cat', 'parent_id' => $parent->id]);
        Examination::factory()->create(['examination_category_id' => $child->id, 'slug' => 'child-exam']);
        ExaminationCategory::factory()->inactive()->create(['slug' => 'inactive-cat']);

        // Parent category page includes descendant examinations.
        $this->get(route('public.examinations.category', 'parent-cat'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Examinations/Category')
                ->has('examinations.data', 1)
                ->where('examinations.data.0.slug', 'child-exam')
                ->has('category.children', 1));

        $this->get(route('public.examinations.category', 'inactive-cat'))->assertNotFound();
        $this->get(route('public.examinations.category', 'does-not-exist'))->assertNotFound();
    }

    public function test_examination_detail_shows_only_published_current_syllabus(): void
    {
        $examination = Examination::factory()->create(['slug' => 'detail-exam']);
        $subject = Subject::factory()->create(['name_en' => 'Mathematics']);
        $published = SyllabusVersion::factory()->publishedCurrent()->create([
            'examination_id' => $examination->id, 'title_en' => 'Published Syllabus',
        ]);
        $published->subjects()->attach($subject->id, [
            'full_marks' => 100, 'pass_marks' => 40, 'weightage' => 50, 'sort_order' => 1,
        ]);
        SyllabusItem::factory()->create([
            'syllabus_version_id' => $published->id, 'subject_id' => $subject->id,
            'title_en' => 'Algebra', 'marks' => 20,
        ]);
        ExaminationReference::factory()->create([
            'referenceable_type' => 'examination', 'referenceable_id' => $examination->id,
            'title_en' => 'Official Notice', 'url' => 'https://example.com/notice',
        ]);
        // Draft + archived + published-but-not-current versions stay hidden.
        SyllabusVersion::factory()->create([
            'examination_id' => $examination->id, 'title_en' => 'Draft Syllabus', 'status' => 'draft',
        ]);
        SyllabusVersion::factory()->create([
            'examination_id' => $examination->id, 'title_en' => 'Old Syllabus',
            'status' => 'published', 'is_current' => false, 'published_at' => now(),
        ]);

        $this->get(route('public.examinations.show', 'detail-exam'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Examinations/Show')
                ->where('examination.slug', 'detail-exam')
                ->has('syllabusVersions', 1)
                ->where('syllabusVersions.0.title_en', 'Published Syllabus')
                ->where('syllabusVersions.0.subjects.0.name_en', 'Mathematics')
                ->where('syllabusVersions.0.items.0.title_en', 'Algebra')
                ->has('examination.references', 1));
    }

    public function test_inactive_or_trashed_examination_is_404(): void
    {
        Examination::factory()->inactive()->create(['slug' => 'inactive-exam']);
        $trashed = Examination::factory()->create(['slug' => 'trashed-exam']);
        $trashed->delete();
        $inactiveCategory = ExaminationCategory::factory()->inactive()->create();
        Examination::factory()->create([
            'examination_category_id' => $inactiveCategory->id, 'slug' => 'exam-in-inactive-category',
        ]);

        $this->get(route('public.examinations.show', 'inactive-exam'))->assertNotFound();
        $this->get(route('public.examinations.show', 'trashed-exam'))->assertNotFound();
        $this->get(route('public.examinations.show', 'exam-in-inactive-category'))->assertNotFound();
    }
}
