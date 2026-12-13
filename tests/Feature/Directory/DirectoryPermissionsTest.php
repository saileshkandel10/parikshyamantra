<?php

namespace Tests\Feature\Directory;

use App\Domain\Identity\Roles;
use App\Models\ExaminationCategory;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectoryPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private array $categoryPayload = [
        'name_en' => 'Perm Category', 'name_ne' => 'अनुमति वर्ग', 'slug' => 'perm-category', 'is_active' => 1,
    ];

    private array $subjectPayload = [
        'name_en' => 'Perm Subject', 'name_ne' => 'अनुमति विषय', 'slug' => 'perm-subject', 'is_active' => 1,
    ];

    public function test_student_and_teacher_cannot_access_directory(): void
    {
        foreach ([Roles::STUDENT, Roles::INTERNAL_TEACHER, Roles::INSTITUTION_OWNER] as $role) {
            $user = $this->makeUser($role);
            $this->actingAs($user)->get(route('admin.categories.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.categories.store'), $this->categoryPayload)->assertForbidden();
        }

        $this->post(route('logout'));
        $this->get(route('admin.categories.index'))->assertRedirect(route('login'));
    }

    public function test_question_reviewer_is_view_only(): void
    {
        $reviewer = $this->makeUser(Roles::QUESTION_REVIEWER);
        $category = ExaminationCategory::factory()->create();

        $this->actingAs($reviewer)->get(route('admin.categories.index'))->assertOk();
        $this->actingAs($reviewer)->get(route('admin.categories.show', $category->id))->assertOk();
        $this->actingAs($reviewer)->get(route('admin.categories.create'))->assertForbidden();
        $this->actingAs($reviewer)->post(route('admin.categories.store'), $this->categoryPayload)->assertForbidden();
        $this->actingAs($reviewer)->delete(route('admin.categories.destroy', $category->id))->assertForbidden();
        $this->actingAs($reviewer)->post(route('admin.categories.bulk'), [
            'action' => 'deactivate', 'ids' => [$category->id],
        ])->assertForbidden();
    }

    public function test_examination_and_academic_managers_can_manage(): void
    {
        foreach ([Roles::EXAMINATION_MANAGER, Roles::ACADEMIC_MANAGER] as $index => $role) {
            $manager = $this->makeUser($role);
            $payload = [...$this->categoryPayload, 'slug' => 'perm-category-'.$index];
            $this->actingAs($manager)->post(route('admin.categories.store'), $payload)
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(2, ExaminationCategory::count());
    }

    public function test_content_editor_manages_syllabus_content_but_not_categories(): void
    {
        $editor = $this->makeUser(Roles::CONTENT_EDITOR);

        // Can view everything in the directory.
        $this->actingAs($editor)->get(route('admin.categories.index'))->assertOk();
        $this->actingAs($editor)->get(route('admin.examinations.index'))->assertOk();

        // Cannot create categories/examinations.
        $this->actingAs($editor)->post(route('admin.categories.store'), $this->categoryPayload)->assertForbidden();

        // Can manage subjects (content module) incl. delete/restore.
        $this->actingAs($editor)->post(route('admin.subjects.store'), $this->subjectPayload)
            ->assertSessionHasNoErrors();
        $subject = Subject::where('slug', 'perm-subject')->firstOrFail();
        $this->actingAs($editor)->delete(route('admin.subjects.destroy', $subject->id))->assertRedirect();
        $this->assertSoftDeleted($subject);
        $this->actingAs($editor)->post(route('admin.subjects.restore', $subject->id))->assertRedirect();
        $this->assertNotSoftDeleted($subject->fresh());
    }

    public function test_accountant_and_support_have_no_directory_access(): void
    {
        foreach ([Roles::ACCOUNTANT, Roles::SUPPORT_AGENT] as $role) {
            $user = $this->makeUser($role);
            $this->actingAs($user)->get(route('admin.categories.index'))->assertForbidden();
        }
    }
}
