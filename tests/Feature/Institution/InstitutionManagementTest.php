<?php

namespace Tests\Feature\Institution;

use App\Domain\Identity\DemoAccounts;
use App\Domain\Identity\Roles;
use App\Domain\Institution\InstitutionService;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\InstitutionInvoice;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\StudentGroup;
use App\Models\SubscriptionPlan;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InstitutionManagementTest extends TestCase
{
    use RefreshDatabase;

    private InstitutionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        (new SubscriptionPlanSeeder)->run();
        $this->service = app(InstitutionService::class);
    }

    private function makeOrg(?User $owner = null, array $attrs = []): array
    {
        $owner ??= User::factory()->withRoles(Roles::INSTITUTION_OWNER)->create();
        $org = Organization::factory()->create(array_merge([
            'owner_user_id' => $owner->id,
            'verification_status' => 'verified',
            'verified_at' => now(),
            'is_public' => true,
        ], $attrs));
        $this->service->ensureSystemRoles($org);
        $this->service->attachMember($org, $owner, 'owner');
        $this->service->assignFreeTrial($org);

        return [$org->fresh(), $owner];
    }

    private function makeStudent(Organization $org): User
    {
        $student = User::factory()->withRoles(Roles::STUDENT)->create();
        $this->service->attachMember($org, $student, 'student');

        return $student;
    }

    private function makeTeacher(Organization $org): User
    {
        $teacher = User::factory()->withRoles(Roles::INTERNAL_TEACHER)->create();
        TeacherProfile::create([
            'user_id' => $teacher->id, 'teacher_type' => 'internal', 'type' => 'internal',
            'slug' => 'teacher-'.$teacher->id, 'is_verified' => true,
            'verification_status' => 'verified', 'verified_at' => now(), 'is_public' => true,
        ]);
        $this->service->attachMember($org, $teacher, 'teacher');

        return $teacher;
    }

    public function test_public_profile_only_for_verified_public_and_no_member_data(): void
    {
        [$org] = $this->makeOrg();
        $this->makeStudent($org);

        $this->get(route('public.institutions.show', $org->slug))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Public/InstitutionProfile')
                ->where('institution.name', $org->name)
                ->missing('institution.members')
                ->missing('institution.invoices'));

        [$private] = $this->makeOrg(null, ['is_public' => false]);
        $this->get(route('public.institutions.show', $private->slug))->assertNotFound();

        [$pending] = $this->makeOrg(null, ['verification_status' => 'pending']);
        $this->get(route('public.institutions.show', $pending->slug))->assertNotFound();
    }

    public function test_admin_verification_assigns_roles_trial_and_notifies(): void
    {
        Notification::fake();
        $admin = User::factory()->withRoles(Roles::ADMIN)->create();
        $owner = User::factory()->withRoles(Roles::INSTITUTION_OWNER)->create();
        $org = Organization::factory()->create([
            'owner_user_id' => $owner->id, 'verification_status' => 'pending', 'is_public' => false,
        ]);
        $org->members()->attach($owner->id, ['membership_role' => 'owner', 'status' => 'active']);

        $this->actingAs($admin)
            ->post(route('admin.institutions.verify', $org), ['decision' => 'verified'])
            ->assertRedirect();

        $org->refresh();
        $this->assertSame('verified', $org->verification_status);
        $this->assertTrue($org->is_public);
        $this->assertSame(5, $org->roles()->where('is_system', true)->count());
        $this->assertNotNull($org->currentSubscription());
        $this->assertSame('free', $org->currentSubscription()->plan->slug);
        Notification::assertSentTo($owner, \App\Notifications\MarketplaceNotification::class);

        // Non-admin cannot verify.
        $student = User::factory()->withRoles(Roles::STUDENT)->create();
        $this->actingAs($student)
            ->post(route('admin.institutions.verify', $org), ['decision' => 'suspended'])
            ->assertForbidden();
    }

    public function test_custom_roles_permission_enforcement_and_escalation_bounds(): void
    {
        [$org, $owner] = $this->makeOrg();
        $staff = User::factory()->withRoles(Roles::INSTITUTION_STAFF)->create();
        $this->service->attachMember($org, $staff, 'staff');

        // Staff system role has students.view but not invoices.view.
        $this->actingAs($staff)->get(route('institution.org.students', $org->slug))->assertOk();
        $this->actingAs($staff)->get(route('institution.org.invoices', $org->slug))->assertForbidden();

        // Owner creates a custom role; staff cannot (no roles.manage).
        $this->actingAs($staff)->post(route('institution.org.roles.store', $org->slug), [
            'name' => 'Hacker', 'permissions' => ['invoices.view'],
        ])->assertForbidden();

        $this->actingAs($owner)->post(route('institution.org.roles.store', $org->slug), [
            'name' => 'Attendance Officer',
            'permissions' => ['profile.view', 'attendance.view', 'attendance.mark'],
        ])->assertRedirect();
        $role = $org->roles()->where('slug', 'attendance-officer')->firstOrFail();

        // Assign it: staff loses students.view, keeps attendance.
        $this->actingAs($owner)->patch(route('institution.org.members.role', [$org->slug, $staff->id]), [
            'organization_role_id' => $role->id,
        ])->assertRedirect();
        $this->actingAs($staff->fresh())->get(route('institution.org.attendance', $org->slug))->assertOk();
        $this->actingAs($staff->fresh())->get(route('institution.org.students', $org->slug))->assertForbidden();

        // Owner system role cannot be edited.
        $ownerRole = $org->roles()->where('slug', 'owner')->firstOrFail();
        $this->actingAs($owner)->patch(route('institution.org.roles.update', [$org->slug, $ownerRole->id]), [
            'name' => 'Owner', 'permissions' => ['profile.view'],
        ])->assertForbidden();
    }

    public function test_admin_cannot_grant_permissions_beyond_own(): void
    {
        [$org, $owner] = $this->makeOrg();
        // Institution admin custom role without invoices.pay.
        $adminUser = User::factory()->withRoles(Roles::INSTITUTION_ADMIN)->create();
        $this->service->attachMember($org, $adminUser, 'admin');
        $limited = $org->roles()->create([
            'name' => 'Limited Admin', 'slug' => 'limited-admin', 'is_system' => false,
            'permissions' => ['profile.view', 'members.view', 'members.manage', 'roles.manage'],
        ]);
        DB::table('organization_user')->where('organization_id', $org->id)
            ->where('user_id', $adminUser->id)->update(['organization_role_id' => $limited->id]);

        $this->actingAs($adminUser->fresh())->post(route('institution.org.roles.store', $org->slug), [
            'name' => 'Too Powerful', 'permissions' => ['invoices.pay'],
        ])->assertSessionHasErrors('permissions');
    }

    public function test_invitation_existing_user_attaches_same_account(): void
    {
        [$org, $owner] = $this->makeOrg();
        $existing = User::factory()->withRoles(Roles::STUDENT)->create();
        $before = User::count();

        $this->actingAs($owner)->post(route('institution.org.invitations.store', $org->slug), [
            'email' => $existing->email, 'membership_role' => 'student',
        ])->assertRedirect();

        $invitation = OrganizationInvitation::firstOrFail();
        $this->assertSame(64, strlen($invitation->token_hash));
        // Recover token via resend flash is not possible; create known token instead.
        $token = 'known-token-for-test-'.str_repeat('a', 20);
        $invitation->update(['token_hash' => hash('sha256', $token)]);

        $this->actingAs($existing)
            ->post(route('institution.invitations.accept', $token))
            ->assertRedirect(route('student.institutions.index'));

        $this->assertSame($before, User::count(), 'No duplicate account may be created.');
        $this->assertSame('student', $existing->fresh()->organizationRole($org));
        $this->assertSame('accepted', $invitation->fresh()->status);
    }

    public function test_invitation_new_email_registers_once_and_expired_rejected(): void
    {
        [$org, $owner] = $this->makeOrg();
        $this->actingAs($owner)->post(route('institution.org.invitations.store', $org->slug), [
            'email' => 'newperson@example.com', 'membership_role' => 'student',
        ])->assertRedirect();
        $invitation = OrganizationInvitation::firstOrFail();
        $token = 'new-user-token-'.str_repeat('b', 20);
        $invitation->update(['token_hash' => hash('sha256', $token)]);

        auth()->logout();
        $this->post(route('institution.invitations.accept', $token), [
            'name' => 'New Person', 'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('student.institutions.index'));

        $user = User::where('email', 'newperson@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(Roles::STUDENT));
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('student', $user->organizationRole($org));

        // Expired invitation cannot be accepted.
        $expired = OrganizationInvitation::create([
            'organization_id' => $org->id, 'email' => 'late@example.com',
            'membership_role' => 'student', 'token_hash' => hash('sha256', 'expired-token'),
            'invited_by' => $owner->id, 'expires_at' => now()->subDay(), 'status' => 'pending',
        ]);
        auth()->logout();
        $this->post(route('institution.invitations.accept', 'expired-token'), [
            'name' => 'Late', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertStatus(422);
        $this->assertSame('expired', $expired->fresh()->status);

        // Revoked invitation cannot be accepted.
        $this->actingAs($owner)->post(route('institution.org.invitations.store', $org->slug), [
            'email' => 'revoked@example.com', 'membership_role' => 'staff',
        ]);
        $revoked = OrganizationInvitation::where('email', 'revoked@example.com')->firstOrFail();
        $revoked->update(['token_hash' => hash('sha256', 'revoked-token')]);
        $this->actingAs($owner)
            ->delete(route('institution.org.invitations.destroy', [$org->slug, $revoked->id]))
            ->assertRedirect();
        auth()->logout();
        $this->post(route('institution.invitations.accept', 'revoked-token'), [
            'name' => 'Revoked', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertStatus(422);
    }

    public function test_student_belongs_to_multiple_institutions_same_account(): void
    {
        [$orgA, $ownerA] = $this->makeOrg();
        [$orgB] = $this->makeOrg();
        $student = $this->makeStudent($orgA);
        $this->service->attachMember($orgB, $student, 'student');

        $this->assertSame(2, $student->fresh()->activeOrganizations()->count());
        $this->actingAs($student)->get(route('student.institutions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('institutions', 2));
    }

    public function test_bulk_import_existing_new_duplicate_group_and_limit(): void
    {
        [$org, $owner] = $this->makeOrg();
        $group = $org->groups()->create(['name_en' => 'Batch A', 'code' => 'BATCH-A', 'status' => 'active']);
        $existing = User::factory()->withRoles(Roles::STUDENT)->create(['email' => 'existing@example.com']);

        $csv = "name,email,phone,group_code\n"
            ."Existing One,existing@example.com,+9779800000001,BATCH-A\n"
            ."New One,newone@example.com,+9779800000002,BATCH-A\n"
            ."Dupe,newone@example.com,,BATCH-A\n"
            ."Bad Group,badgroup@example.com,,NOPE\n"
            ."Bad Email,not-an-email,,\n";
        $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

        $this->actingAs($owner)->post(route('institution.org.students.import', $org->slug), [
            'file' => $file,
        ])->assertRedirect();

        $report = session('import_report');
        $this->assertSame(1, $report['created']);
        $this->assertSame(1, $report['attached']);
        $this->assertCount(1, $report['credentials']);
        $this->assertNotEmpty($report['errors']);

        $new = User::where('email', 'newone@example.com')->firstOrFail();
        $this->assertTrue($new->must_change_password);
        $this->assertNull($new->email_verified_at);
        $this->assertSame('student', $new->organizationRole($org));
        $this->assertTrue($group->students()->where('users.id', $new->id)->exists());
        $this->assertTrue($group->students()->where('users.id', $existing->id)->exists());

        // Imported student is forced to change the temporary password.
        $this->actingAs($new)->get(route('student.dashboard'))
            ->assertRedirect(route('profile.show'));

        // Limit: shrink plan to current usage, next import row errors.
        $plan = SubscriptionPlan::where('slug', 'free')->firstOrFail();
        $plan->update(['student_limit' => $org->studentMembers()->count()]);
        $csv2 = "name,email,phone,group_code\nOverflow,overflow@example.com,,\n";
        $this->actingAs($owner)->post(route('institution.org.students.import', $org->slug), [
            'file' => UploadedFile::fake()->createWithContent('s2.csv', $csv2),
        ])->assertRedirect();
        $this->assertNull(User::where('email', 'overflow@example.com')->first());
        $this->assertStringContainsString('limit', implode(' ', session('import_report')['errors']));
    }

    public function test_groups_multiple_teachers_and_cross_org_group_blocked(): void
    {
        [$org, $owner] = $this->makeOrg();
        [$otherOrg] = $this->makeOrg();
        $teacher1 = $this->makeTeacher($org);
        $teacher2 = $this->makeTeacher($org);
        $student = $this->makeStudent($org);

        $this->actingAs($owner)->post(route('institution.org.groups.store', $org->slug), [
            'name_en' => 'Loksewa Batch', 'code' => 'LOK-2082', 'status' => 'active',
        ])->assertRedirect();
        $group = StudentGroup::where('code', 'LOK-2082')->firstOrFail();

        foreach ([$teacher1, $teacher2] as $i => $teacher) {
            $this->actingAs($owner)->post(
                route('institution.org.groups.teachers.store', [$org->slug, $group->id]),
                ['user_id' => $teacher->id, 'is_lead' => $i === 0]
            )->assertRedirect();
        }
        $this->assertSame(2, $group->teachers()->count());
        $this->assertTrue((bool) $group->teachers()->where('users.id', $teacher1->id)->first()->pivot->is_lead);

        $this->actingAs($owner)->post(
            route('institution.org.groups.students.store', [$org->slug, $group->id]),
            ['user_id' => $student->id]
        )->assertRedirect();
        $this->assertSame(1, $group->students()->count());

        // Non-member of org B: 403 before any group lookup.
        $this->actingAs($owner)->get(route('institution.org.groups.show', [$otherOrg->slug, $group->id]))
            ->assertForbidden();
        // Member of both orgs addressing org A's group under org B: 404.
        $this->service->attachMember($otherOrg, $owner, 'admin');
        $this->actingAs($owner)->get(route('institution.org.groups.show', [$otherOrg->slug, $group->id]))
            ->assertNotFound();
        // Duplicate code in same org rejected, allowed in another org.
        $this->actingAs($owner)->post(route('institution.org.groups.store', $org->slug), [
            'name_en' => 'Dupe', 'code' => 'LOK-2082',
        ])->assertSessionHasErrors('code');
    }

    public function test_course_assignment_enroll_unassign_and_new_member(): void
    {
        [$org, $owner] = $this->makeOrg();
        $student = $this->makeStudent($org);
        $group = $org->groups()->create(['name_en' => 'Batch', 'code' => 'B1', 'status' => 'active']);
        DB::table('group_students')->insert([
            'student_group_id' => $group->id, 'user_id' => $student->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $course = Course::create([
            'slug' => 'free-course-'.uniqid(), 'title_en' => 'Free Course', 'title_ne' => 'नि:शुल्क',
            'access_type' => 'free', 'status' => 'published', 'owner_type' => 'platform',
            'language_mode' => 'bilingual', 'level' => 'all',
        ]);

        $this->actingAs($owner)->post(route('institution.org.courses.assign', $org->slug), [
            'course_id' => $course->id, 'group_id' => $group->id,
        ])->assertRedirect();

        $enrollment = Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertSame('organization', $enrollment->source);
        $this->assertSame($org->id, $enrollment->organization_id);
        $this->assertSame('active', $enrollment->status);

        // New group member auto-enrolled.
        $late = $this->makeStudent($org);
        $this->actingAs($owner)->post(
            route('institution.org.groups.students.store', [$org->slug, $group->id]),
            ['user_id' => $late->id]
        )->assertRedirect();
        $this->assertTrue(Enrollment::where('user_id', $late->id)
            ->where('course_id', $course->id)->where('status', 'active')->exists());

        // Paid third-party course blocked.
        $paid = Course::create([
            'slug' => 'paid-course-'.uniqid(), 'title_en' => 'Paid Course', 'title_ne' => 'सशुल्क',
            'access_type' => 'paid', 'price' => 1000, 'status' => 'published',
            'owner_type' => 'teacher', 'language_mode' => 'bilingual', 'level' => 'all',
        ]);
        $this->actingAs($owner)->post(route('institution.org.courses.assign', $org->slug), [
            'course_id' => $paid->id,
        ])->assertSessionHasErrors('course_id');

        // Unassign cancels org-sourced enrollments only.
        $assignment = $org->courseAssignments()->where('status', 'active')->firstOrFail();
        $this->actingAs($owner)->delete(
            route('institution.org.courses.unassign', [$org->slug, $assignment->id])
        )->assertRedirect();
        $this->assertSame('cancelled', $enrollment->fresh()->status);
    }

    public function test_org_test_assignment_attempt_authorization_and_cross_org(): void
    {
        [$org, $owner] = $this->makeOrg();
        [$otherOrg] = $this->makeOrg();
        $assigned = $this->makeStudent($org);
        $unassigned = $this->makeStudent($org);
        $outsider = $this->makeStudent($otherOrg);
        $group = $org->groups()->create(['name_en' => 'Batch', 'code' => 'B1', 'status' => 'active']);
        DB::table('group_students')->insert([
            'student_group_id' => $group->id, 'user_id' => $assigned->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $test = ExamTest::create([
            'title_en' => 'Org Test', 'title_ne' => 'संस्था परीक्षा', 'slug' => 'org-test-'.uniqid(),
            'created_by' => $owner->id, 'organization_id' => $org->id, 'visibility' => 'organization',
            'status' => 'published', 'test_type' => 'mock',
            'duration_minutes' => 30, 'negative_marking_mode' => 'none', 'access_type' => 'free',
            'result_visibility' => 'immediate', 'answer_key_release' => 'after_result',
            'language_mode' => 'bilingual',
        ]);

        $version = \App\Models\TestVersion::create([
            'exam_test_id' => $test->id, 'version_number' => 1,
            'snapshot' => ['questions' => []], 'content_hash' => str_repeat('a', 64),
            'created_by' => $owner->id, 'created_at' => now(),
        ]);
        $test->update(['published_version_id' => $version->id]);

        $this->actingAs($owner)->post(route('institution.org.tests.assign', $org->slug), [
            'exam_test_id' => $test->id, 'group_id' => $group->id,
        ])->assertRedirect();

        // Assigned student sees it; unassigned member and outsider do not.
        $this->actingAs($assigned)->get(route('student.tests.show', $test))->assertOk();
        $this->actingAs($unassigned)->get(route('student.tests.show', $test))->assertForbidden();
        $this->actingAs($outsider)->get(route('student.tests.show', $test))->assertForbidden();

        // Attempt start blocked for unassigned + outsider.
        $this->actingAs($unassigned)->post(route('student.tests.start', $test))->assertForbidden();
        $this->actingAs($outsider)->post(route('student.tests.start', $test))->assertForbidden();
    }

    public function test_schedule_notifies_group_students(): void
    {
        Notification::fake();
        [$org, $owner] = $this->makeOrg();
        $student = $this->makeStudent($org);
        $group = $org->groups()->create(['name_en' => 'Batch', 'code' => 'B1', 'status' => 'active']);
        DB::table('group_students')->insert([
            'student_group_id' => $group->id, 'user_id' => $student->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('institution.org.schedules.store', $org->slug), [
            'title' => 'Mock Exam', 'group_id' => $group->id,
            'starts_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'mode' => 'offline', 'venue' => 'Hall A', 'status' => 'scheduled',
        ])->assertRedirect();

        Notification::assertSentTo($student, \App\Notifications\MarketplaceNotification::class);
        $this->actingAs($student)->get(route('student.institutions.schedules'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('upcoming', 1));
    }

    public function test_attendance_mark_percent_and_isolation(): void
    {
        [$org, $owner] = $this->makeOrg();
        [$otherOrg, $otherOwner] = $this->makeOrg();
        $s1 = $this->makeStudent($org);
        $s2 = $this->makeStudent($org);
        $group = $org->groups()->create(['name_en' => 'Batch', 'code' => 'B1', 'status' => 'active']);
        foreach ([$s1, $s2] as $s) {
            DB::table('group_students')->insert([
                'student_group_id' => $group->id, 'user_id' => $s->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($owner)->post(route('institution.org.attendance.store', $org->slug), [
            'title' => 'Morning class', 'session_date' => now()->toDateString(), 'group_id' => $group->id,
            'records' => [
                ['user_id' => $s1->id, 'status' => 'present'],
                ['user_id' => $s2->id, 'status' => 'absent'],
            ],
        ])->assertRedirect();

        $this->actingAs($s1)->get(route('student.institutions.attendance'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.percent', 100));
        $this->actingAs($s2)->get(route('student.institutions.attendance'))
            ->assertInertia(fn ($page) => $page->where('summary.percent', 0));

        // Other org owner cannot see this org's attendance page.
        $this->actingAs($otherOwner)->get(route('institution.org.attendance', $org->slug))->assertForbidden();

        // Non-member student record rejected.
        $outsider = $this->makeStudent($otherOrg);
        $this->actingAs($owner)->post(route('institution.org.attendance.store', $org->slug), [
            'title' => 'Bad', 'session_date' => now()->toDateString(),
            'records' => [['user_id' => $outsider->id, 'status' => 'present']],
        ])->assertSessionHasErrors('records');
    }

    public function test_analytics_and_exports_are_org_scoped(): void
    {
        [$org, $owner] = $this->makeOrg();
        [$otherOrg] = $this->makeOrg();
        $this->makeStudent($org);
        $this->makeStudent($org);
        $this->makeStudent($otherOrg);

        $this->actingAs($owner)->get(route('institution.org.analytics', $org->slug))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.students', 2));

        $response = $this->actingAs($owner)
            ->get(route('institution.org.reports.export', [$org->slug, 'students']));
        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertSame(3, substr_count(trim($content), "\n") + 1); // header + 2 students
    }

    public function test_subscription_limits_and_upgrade_invoice_flow(): void
    {
        [$org, $owner] = $this->makeOrg();
        $admin = User::factory()->withRoles(Roles::ADMIN)->create();
        $starter = SubscriptionPlan::where('slug', 'starter')->firstOrFail();

        // Upgrade request creates issued invoice.
        $this->actingAs($owner)->post(route('institution.org.subscription.upgrade', $org->slug), [
            'plan_id' => $starter->id,
        ])->assertRedirect(route('institution.org.invoices', $org->slug));
        $invoice = InstitutionInvoice::where('organization_id', $org->id)->firstOrFail();
        $this->assertSame('issued', $invoice->status);
        $this->assertSame((float) $starter->price, (float) $invoice->total);

        // Printable invoice visible to org, not to other org owner.
        $this->actingAs($owner)->get(route('institution.org.invoices.print', [$org->slug, $invoice->id]))
            ->assertOk();
        [$otherOrg, $otherOwner] = $this->makeOrg();
        $this->actingAs($otherOwner)->get(route('institution.org.invoices.print', [$org->slug, $invoice->id]))
            ->assertForbidden();
        $this->actingAs($otherOwner)->get(route('institution.org.invoices.print', [$otherOrg->slug, $invoice->id]))
            ->assertNotFound();

        // Admin marks paid -> subscription activates on Starter.
        $this->actingAs($admin)->post(route('admin.institution-invoices.mark-paid', $invoice), [
            'payment_method' => 'bank', 'payment_reference' => 'REF-1',
        ])->assertRedirect();
        $this->assertSame('paid', $invoice->fresh()->status);
        $current = $org->fresh()->currentSubscription();
        $this->assertSame('starter', $current->plan->slug);
        $this->assertSame('active', $current->status);

        // Overdue computed status.
        $overdue = InstitutionInvoice::create([
            'organization_id' => $org->id, 'invoice_number' => 'INV-OVERDUE-1',
            'items' => [['description' => 'x', 'amount' => 100]], 'subtotal' => 100,
            'total' => 100, 'status' => 'issued', 'issued_at' => now()->subDays(20),
            'due_at' => now()->subDays(5),
        ]);
        $this->assertSame('overdue', $overdue->displayStatus());
    }

    public function test_cross_org_matrix_forbidden(): void
    {
        [$orgA, $ownerA] = $this->makeOrg();
        [$orgB] = $this->makeOrg();
        $this->makeStudent($orgB);

        $routes = [
            'institution.org.dashboard', 'institution.org.profile', 'institution.org.members',
            'institution.org.students', 'institution.org.groups', 'institution.org.teachers',
            'institution.org.courses', 'institution.org.tests', 'institution.org.schedules',
            'institution.org.attendance', 'institution.org.analytics', 'institution.org.reports',
            'institution.org.subscription', 'institution.org.invoices',
        ];
        foreach ($routes as $name) {
            $this->actingAs($ownerA)->get(route($name, $orgB->slug))
                ->assertForbidden("{$name} must be forbidden cross-org");
        }
        $this->actingAs($ownerA)
            ->get(route('institution.org.reports.export', [$orgB->slug, 'students']))
            ->assertForbidden();

        // Guest is redirected to login.
        auth()->logout();
        $this->get(route('institution.org.dashboard', $orgA->slug))->assertRedirect(route('login'));
    }

    public function test_demo_institute_has_batch_schedule_and_subscription(): void
    {
        config([
            'identity.demo.enabled' => true,
            'identity.demo.password' => 'Demo@Parikshya2026!',
        ]);
        $this->assertTrue(app(DemoAccounts::class)->ensure(true));
        // Idempotent second run.
        $this->assertTrue(app(DemoAccounts::class)->ensure(true));

        $org = Organization::where('slug', DemoAccounts::ORG_SLUG)->firstOrFail();
        $this->assertSame('verified', $org->verification_status);
        $this->assertSame(5, $org->roles()->where('is_system', true)->count());
        $group = StudentGroup::where('organization_id', $org->id)
            ->where('code', DemoAccounts::GROUP_CODE)->firstOrFail();
        $student = User::where('email', 'student@demo.parikshyamantra.local')->firstOrFail();
        $teacher = User::where('email', 'teacher@demo.parikshyamantra.local')->firstOrFail();
        $this->assertTrue($group->students()->where('users.id', $student->id)->exists());
        $this->assertTrue($group->teachers()->where('users.id', $teacher->id)->exists());
        $this->assertTrue($org->schedules()->where('starts_at', '>', now())->exists());
        $this->assertNotNull($org->currentSubscription());

        $owner = User::where('email', 'institution@demo.parikshyamantra.local')->firstOrFail();
        $this->actingAs($owner)->get(route('institution.org.dashboard', $org->slug))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.groups', 1)
                ->where('stats.students', 1)
                ->has('upcomingSchedules', 1));
    }
}
