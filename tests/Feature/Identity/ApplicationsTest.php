<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Roles;
use App\Models\InstitutionApplication;
use App\Models\Organization;
use App\Models\TeacherApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_application_approve_assigns_role_and_profile(): void
    {
        Storage::fake('private');
        $student = $this->makeUser(Roles::STUDENT);
        $admin = $this->makeUser(Roles::ADMIN);

        $this->actingAs($student)->post(route('applications.teacher.store'), [
            'preferred_type' => 'external',
            'qualification' => 'MSc Mathematics',
            'experience_years' => 6,
            'subjects' => 'Mathematics, Statistics',
            'bio' => 'Teaching since 2019.',
            'document' => UploadedFile::fake()->create('cv.pdf', 120, 'application/pdf'),
        ])->assertSessionHas('success');

        $application = TeacherApplication::firstOrFail();
        $this->assertSame(TeacherApplication::STATUS_PENDING, $application->status);
        $this->assertNotNull($application->document_path);
        Storage::disk('private')->assertExists($application->document_path);

        // One pending application at a time.
        $this->actingAs($student)->post(route('applications.teacher.store'), [
            'preferred_type' => 'internal',
            'qualification' => 'MSc',
            'experience_years' => 1,
            'subjects' => 'Math',
        ])->assertSessionHasErrors('preferred_type');
        $this->assertDatabaseCount('teacher_applications', 1);

        // Student cannot review their own application.
        $this->actingAs($student)
            ->post(route('admin.teacher-applications.review', $application), ['decision' => 'approved'])
            ->assertForbidden();

        // Admin approves as INTERNAL teacher (overrides preference).
        $this->actingAs($admin)
            ->post(route('admin.teacher-applications.review', $application), [
                'decision' => 'approved',
                'teacher_type' => 'internal',
                'review_notes' => 'Strong profile.',
            ])->assertRedirect(route('admin.teacher-applications.index'));

        $student->refresh();
        $this->assertTrue($student->hasRole(Roles::INTERNAL_TEACHER));
        $this->assertTrue($student->hasRole(Roles::STUDENT)); // multi-role preserved
        $profile = $student->teacherProfile;
        $this->assertNotNull($profile);
        $this->assertSame('internal', $profile->type);
        $this->assertTrue($profile->is_verified);
        $this->assertNotNull($profile->verified_at);

        $application->refresh();
        $this->assertSame(TeacherApplication::STATUS_APPROVED, $application->status);
        $this->assertSame($admin->id, $application->reviewer_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher-application.approved']);

        // Teacher portal now accessible.
        $this->actingAs($student)->get('/teacher')->assertOk();
    }

    public function test_teacher_application_reject_path_and_reapply(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $manager = $this->makeUser(Roles::ACADEMIC_MANAGER);

        $this->actingAs($student)->post(route('applications.teacher.store'), [
            'preferred_type' => 'external',
            'qualification' => 'BSc',
            'experience_years' => 0,
            'subjects' => 'Science',
        ]);
        $application = TeacherApplication::firstOrFail();

        // Rejection requires notes.
        $this->actingAs($manager)
            ->post(route('admin.teacher-applications.review', $application), ['decision' => 'rejected'])
            ->assertSessionHasErrors('review_notes');

        $this->actingAs($manager)
            ->post(route('admin.teacher-applications.review', $application), [
                'decision' => 'rejected',
                'review_notes' => 'Please add teaching experience details.',
            ])->assertSessionHas('success');

        $this->assertSame(TeacherApplication::STATUS_REJECTED, $application->fresh()->status);
        $this->assertFalse($student->fresh()->hasAnyRole(Roles::teacherPortal()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher-application.rejected']);

        // Applicant can reapply after rejection.
        $this->actingAs($student)->post(route('applications.teacher.store'), [
            'preferred_type' => 'external',
            'qualification' => 'BSc, 2 yrs tutoring',
            'experience_years' => 2,
            'subjects' => 'Science',
        ])->assertSessionHas('success');
        $this->assertDatabaseCount('teacher_applications', 2);
    }

    public function test_institution_application_approve_creates_organization_owner_and_role(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $admin = $this->makeUser(Roles::ADMIN);

        $this->actingAs($student)->post(route('applications.institution.store'), [
            'organization_name' => 'Himalaya Loksewa Academy',
            'type' => 'consultancy',
            'registration_number' => 'REG-12345',
            'address' => 'Putalisadak',
            'district' => 'Kathmandu',
            'contact_email' => 'info@himalaya.example',
            'contact_phone' => '9841234567',
            'description' => 'Loksewa preparation.',
        ])->assertSessionHas('success');

        $application = InstitutionApplication::firstOrFail();
        $this->assertSame('+9779841234567', $application->contact_phone);

        $this->actingAs($admin)
            ->post(route('admin.institution-applications.review', $application), [
                'decision' => 'approved',
            ])->assertRedirect(route('admin.institution-applications.index'));

        $organization = Organization::firstOrFail();
        $this->assertSame('Himalaya Loksewa Academy', $organization->name);
        $this->assertSame('himalaya-loksewa-academy', $organization->slug);
        $this->assertSame(Organization::STATUS_ACTIVE, $organization->status);
        $this->assertSame($student->id, $organization->owner_user_id);

        $student->refresh();
        $this->assertTrue($student->hasRole(Roles::INSTITUTION_OWNER));
        $this->assertSame('owner', $student->organizationRole($organization));
        $this->assertTrue($student->belongsToOrganization($organization));

        $application->refresh();
        $this->assertSame($organization->id, $application->organization_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'institution-application.approved']);

        // Institution portal + organization detail accessible.
        $this->actingAs($student)->get('/institution')->assertOk();
        $this->actingAs($student)
            ->get(route('institution.organizations.show', $organization))
            ->assertOk();
    }

    public function test_institution_application_reject_path(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $admin = $this->makeUser(Roles::ADMIN);

        $this->actingAs($student)->post(route('applications.institution.store'), [
            'organization_name' => 'Unknown Institute',
            'type' => 'institution',
            'contact_email' => 'x@example.com',
        ]);
        $application = InstitutionApplication::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.institution-applications.review', $application), [
                'decision' => 'rejected',
                'review_notes' => 'Registration document missing.',
            ])->assertSessionHas('success');

        $this->assertSame(InstitutionApplication::STATUS_REJECTED, $application->fresh()->status);
        $this->assertDatabaseCount('organizations', 0);
        $this->assertFalse($student->fresh()->hasRole(Roles::INSTITUTION_OWNER));
    }
}
