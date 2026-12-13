<?php

namespace Tests\Feature\Directory;

use App\Domain\Identity\Roles;
use App\Models\ExamLevel;
use App\Models\Examination;
use App\Models\ExaminationReference;
use App\Models\Subject;
use App\Models\Subtopic;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Models\Topic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SyllabusTest extends TestCase
{
    use RefreshDatabase;

    public function test_publish_sets_single_current_version_per_examination_and_level(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $examination = Examination::factory()->create();
        $first = SyllabusVersion::factory()->publishedCurrent()->create(['examination_id' => $examination->id]);
        $second = SyllabusVersion::factory()->create(['examination_id' => $examination->id]);

        $this->actingAs($manager)
            ->post(route('admin.syllabus-versions.publish', $second->id))
            ->assertRedirect();

        $this->assertFalse($first->fresh()->is_current);
        $second->refresh();
        $this->assertTrue($second->is_current);
        $this->assertSame('published', $second->status);
        $this->assertNotNull($second->published_at);
    }

    public function test_saving_current_version_unsets_previous_and_stamps_published_at(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $examination = Examination::factory()->create();
        $first = SyllabusVersion::factory()->publishedCurrent()->create(['examination_id' => $examination->id]);

        $this->actingAs($manager)->post(route('admin.syllabus-versions.store'), [
            'examination_id' => $examination->id,
            'title_en' => 'New Syllabus', 'title_ne' => 'नयाँ पाठ्यक्रम',
            'version_label' => '2082', 'status' => 'published',
            'is_current' => 1, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($first->fresh()->is_current);
        $new = SyllabusVersion::where('version_label', '2082')->firstOrFail();
        $this->assertTrue($new->is_current);
        $this->assertNotNull($new->published_at);
    }

    public function test_version_label_unique_including_null_level_and_level_must_match_examination(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $examination = Examination::factory()->create();
        $otherExamination = Examination::factory()->create();
        $foreignLevel = ExamLevel::factory()->create(['examination_id' => $otherExamination->id]);
        SyllabusVersion::factory()->create([
            'examination_id' => $examination->id, 'exam_level_id' => null, 'version_label' => '2081',
        ]);

        $base = [
            'examination_id' => $examination->id,
            'title_en' => 'Syllabus', 'title_ne' => 'पाठ्यक्रम',
            'version_label' => '2081', 'status' => 'draft', 'is_active' => 1,
        ];

        $this->actingAs($manager)->post(route('admin.syllabus-versions.store'), $base)
            ->assertSessionHasErrors('version_label');

        $this->actingAs($manager)->post(route('admin.syllabus-versions.store'), [
            ...$base, 'version_label' => '2082', 'exam_level_id' => $foreignLevel->id,
        ])->assertSessionHasErrors('exam_level_id');
    }

    public function test_attach_update_detach_subjects_with_marks_validation(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $version = SyllabusVersion::factory()->create();
        $subject = Subject::factory()->create();

        // Pass marks cannot exceed full marks.
        $this->actingAs($manager)->post(route('admin.syllabus-versions.subjects.store', $version->id), [
            'subject_id' => $subject->id, 'full_marks' => 50, 'pass_marks' => 60,
        ])->assertSessionHasErrors('pass_marks');

        $this->actingAs($manager)->post(route('admin.syllabus-versions.subjects.store', $version->id), [
            'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 40, 'weightage' => 25, 'sort_order' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('syllabus_version_subject', [
            'syllabus_version_id' => $version->id, 'subject_id' => $subject->id, 'full_marks' => 100,
        ]);

        // Duplicate attach rejected.
        $this->actingAs($manager)->post(route('admin.syllabus-versions.subjects.store', $version->id), [
            'subject_id' => $subject->id,
        ])->assertSessionHasErrors('subject_id');

        $this->actingAs($manager)->put(
            route('admin.syllabus-versions.subjects.update', [$version->id, $subject->id]),
            ['full_marks' => 50, 'pass_marks' => 20, 'weightage' => 10, 'sort_order' => 2]
        )->assertSessionHasNoErrors();
        $this->assertDatabaseHas('syllabus_version_subject', [
            'syllabus_version_id' => $version->id, 'subject_id' => $subject->id, 'full_marks' => 50,
        ]);

        $this->actingAs($manager)->delete(
            route('admin.syllabus-versions.subjects.destroy', [$version->id, $subject->id])
        )->assertRedirect();
        $this->assertDatabaseMissing('syllabus_version_subject', [
            'syllabus_version_id' => $version->id, 'subject_id' => $subject->id,
        ]);
    }

    public function test_syllabus_item_chain_consistency(): void
    {
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $version = SyllabusVersion::factory()->create();
        $subject = Subject::factory()->create();
        $otherSubject = Subject::factory()->create();
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);
        $subtopic = Subtopic::factory()->create(['topic_id' => $topic->id]);
        $otherTopic = Topic::factory()->create(['subject_id' => $otherSubject->id]);

        $base = [
            'syllabus_version_id' => $version->id,
            'title_en' => 'Item', 'title_ne' => 'बुँदा', 'is_active' => 1,
        ];

        // Topic does not belong to subject.
        $this->actingAs($manager)->post(route('admin.syllabus-items.store'), [
            ...$base, 'subject_id' => $otherSubject->id, 'topic_id' => $topic->id,
        ])->assertSessionHasErrors('topic_id');

        // Subtopic does not belong to topic.
        $this->actingAs($manager)->post(route('admin.syllabus-items.store'), [
            ...$base, 'subject_id' => $otherSubject->id, 'topic_id' => $otherTopic->id, 'subtopic_id' => $subtopic->id,
        ])->assertSessionHasErrors('subtopic_id');

        // Valid chain.
        $this->actingAs($manager)->post(route('admin.syllabus-items.store'), [
            ...$base, 'subject_id' => $subject->id, 'topic_id' => $topic->id, 'subtopic_id' => $subtopic->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, SyllabusItem::count());

        // Parent from another syllabus version rejected.
        $foreignParent = SyllabusItem::factory()->create();
        $this->actingAs($manager)->post(route('admin.syllabus-items.store'), [
            ...$base, 'parent_id' => $foreignParent->id,
        ])->assertSessionHasErrors('parent_id');
    }

    public function test_reference_requires_url_or_document_and_uploads_to_public_disk(): void
    {
        Storage::fake('public');
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $examination = Examination::factory()->create();

        $base = [
            'referenceable_type' => 'examination',
            'referenceable_id' => $examination->id,
            'title_en' => 'Official Syllabus PDF', 'title_ne' => 'आधिकारिक पाठ्यक्रम',
            'type' => 'official_syllabus', 'is_active' => 1,
        ];

        $this->actingAs($manager)->post(route('admin.references.store'), $base)
            ->assertSessionHasErrors('url');

        $this->actingAs($manager)->post(route('admin.references.store'), [
            ...$base,
            'document' => UploadedFile::fake()->create('syllabus.pdf', 120, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $reference = ExaminationReference::firstOrFail();
        $this->assertNotNull($reference->document_path);
        Storage::disk('public')->assertExists($reference->document_path);
        $this->assertSame('examination', $reference->referenceable_type);
        $this->assertTrue($reference->referenceable->is($examination));

        // Wrong target type/id combination rejected.
        $this->actingAs($manager)->post(route('admin.references.store'), [
            ...$base, 'referenceable_type' => 'subject', 'url' => 'https://example.com/x',
        ])->assertSessionHasErrors('referenceable_id');
    }
}
