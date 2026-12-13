<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Roles;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_of_org_a_cannot_access_org_b(): void
    {
        $this->seedRoles();

        $ownerA = User::factory()->withRoles(Roles::INSTITUTION_OWNER)->create();
        $orgA = Organization::factory()->create(['owner_user_id' => $ownerA->id]);
        $orgA->members()->attach($ownerA->id, ['membership_role' => 'owner', 'status' => 'active']);

        $ownerB = User::factory()->withRoles(Roles::INSTITUTION_OWNER)->create();
        $orgB = Organization::factory()->create(['owner_user_id' => $ownerB->id]);
        $orgB->members()->attach($ownerB->id, ['membership_role' => 'owner', 'status' => 'active']);

        // Own organization: ok. Other organization: 403.
        $this->actingAs($ownerA)->get(route('institution.organizations.show', $orgA))->assertOk();
        $this->actingAs($ownerA)->get(route('institution.organizations.show', $orgB))->assertForbidden();

        // Member management on org B also forbidden.
        $outsider = User::factory()->withRoles(Roles::STUDENT)->create();
        $this->actingAs($ownerA)
            ->post(route('institution.organizations.members.store', $orgB), [
                'email' => $outsider->email,
                'membership_role' => 'staff',
            ])->assertForbidden();

        // Dashboard lists only own organizations.
        $this->actingAs($ownerA)->get('/institution')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('organizations', 1)
                ->where('organizations.0.id', $orgA->id));
    }

    public function test_teacher_of_one_institution_cannot_access_another(): void
    {
        $this->seedRoles();

        $teacher = User::factory()->withRoles(Roles::EXTERNAL_TEACHER)->create();
        $orgA = Organization::factory()->create();
        $orgA->members()->attach($teacher->id, ['membership_role' => 'teacher', 'status' => 'active']);

        $orgB = Organization::factory()->create();

        $this->actingAs($teacher)->get(route('institution.organizations.show', $orgA))->assertOk();
        $this->actingAs($teacher)->get(route('institution.organizations.show', $orgB))->assertForbidden();

        // Teacher membership does not grant member management anywhere.
        $candidate = User::factory()->withRoles(Roles::STUDENT)->create();
        $this->actingAs($teacher)
            ->post(route('institution.organizations.members.store', $orgA), [
                'email' => $candidate->email,
                'membership_role' => 'student',
            ])->assertForbidden();

        // Scoped permission helper agrees.
        $this->assertTrue($teacher->hasOrganizationPermission($orgA, 'organizations.view'));
        $this->assertFalse($teacher->hasOrganizationPermission($orgB, 'organizations.view'));
        $this->assertFalse($teacher->hasOrganizationPermission($orgA, 'organizations.members.manage'));
    }

    public function test_institution_staff_cannot_manage_members_but_owner_can(): void
    {
        $this->seedRoles();

        $owner = User::factory()->withRoles(Roles::INSTITUTION_OWNER)->create();
        $staff = User::factory()->withRoles(Roles::INSTITUTION_STAFF)->create();
        $candidate = User::factory()->withRoles(Roles::STUDENT)->create();

        $org = Organization::factory()->create(['owner_user_id' => $owner->id]);
        $org->members()->attach($owner->id, ['membership_role' => 'owner', 'status' => 'active']);
        $org->members()->attach($staff->id, ['membership_role' => 'staff', 'status' => 'active']);

        // Staff can view but not manage members.
        $this->actingAs($staff)->get(route('institution.organizations.show', $org))->assertOk();
        $this->actingAs($staff)
            ->post(route('institution.organizations.members.store', $org), [
                'email' => $candidate->email,
                'membership_role' => 'student',
            ])->assertForbidden();

        // Owner adds the candidate as teacher member; audited.
        $this->actingAs($owner)
            ->post(route('institution.organizations.members.store', $org), [
                'email' => $candidate->email,
                'membership_role' => 'teacher',
            ])->assertSessionHas('success');
        $this->assertSame('teacher', $candidate->fresh()->organizationRole($org));
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.member-added']);

        // Owner cannot be removed; candidate can.
        $this->actingAs($owner)
            ->delete(route('institution.organizations.members.destroy', [$org, $owner]))
            ->assertForbidden();
        $this->actingAs($owner)
            ->delete(route('institution.organizations.members.destroy', [$org, $candidate]))
            ->assertSessionHas('success');
        $this->assertFalse($candidate->fresh()->belongsToOrganization($org));
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.member-removed']);
    }

    public function test_org_admin_cannot_escalate_to_owner_or_admin(): void
    {
        $this->seedRoles();

        $owner = User::factory()->withRoles(Roles::INSTITUTION_OWNER)->create();
        $orgAdmin = User::factory()->withRoles(Roles::INSTITUTION_ADMIN)->create();
        $candidate = User::factory()->withRoles(Roles::STUDENT)->create();

        $org = Organization::factory()->create(['owner_user_id' => $owner->id]);
        $org->members()->attach($owner->id, ['membership_role' => 'owner', 'status' => 'active']);
        $org->members()->attach($orgAdmin->id, ['membership_role' => 'admin', 'status' => 'active']);

        // Admin adding staff: ok. Admin adding admin/owner: forbidden.
        $this->actingAs($orgAdmin)
            ->post(route('institution.organizations.members.store', $org), [
                'email' => $candidate->email,
                'membership_role' => 'staff',
            ])->assertSessionHas('success');

        $second = User::factory()->withRoles(Roles::STUDENT)->create();
        $this->actingAs($orgAdmin)
            ->post(route('institution.organizations.members.store', $org), [
                'email' => $second->email,
                'membership_role' => 'admin',
            ])->assertForbidden();

        // Admin cannot remove the owner or change owner role.
        $this->actingAs($orgAdmin)
            ->delete(route('institution.organizations.members.destroy', [$org, $owner]))
            ->assertForbidden();
        $this->actingAs($orgAdmin)
            ->patch(route('institution.organizations.members.update', [$org, $candidate]), [
                'membership_role' => 'owner',
            ])->assertForbidden();
    }

    public function test_central_admin_has_oversight_but_not_member_management(): void
    {
        $this->seedRoles();

        $admin = User::factory()->withRoles(Roles::ADMIN)->create();
        $org = Organization::factory()->create();
        $candidate = User::factory()->withRoles(Roles::STUDENT)->create();

        // Oversight: central admin can view any organization.
        $this->actingAs($admin)->get(route('institution.organizations.show', $org))->assertOk();
        $this->actingAs($admin)->get('/admin/organizations')->assertOk();

        // But member management belongs to the organization itself.
        $this->actingAs($admin)
            ->post(route('institution.organizations.members.store', $org), [
                'email' => $candidate->email,
                'membership_role' => 'staff',
            ])->assertForbidden();
    }

    public function test_suspended_membership_grants_no_access(): void
    {
        $this->seedRoles();

        $staff = User::factory()->withRoles(Roles::INSTITUTION_STAFF)->create();
        $org = Organization::factory()->create();
        $org->members()->attach($staff->id, ['membership_role' => 'staff', 'status' => 'suspended']);

        $this->actingAs($staff)
            ->get(route('institution.organizations.show', $org))
            ->assertForbidden();
        $this->assertFalse($staff->belongsToOrganization($org));
    }
}
