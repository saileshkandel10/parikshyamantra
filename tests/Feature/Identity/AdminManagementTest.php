<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Roles;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_17_roles_and_is_idempotent(): void
    {
        $this->seedRoles();
        $this->seedRoles(); // second run must not duplicate or fail

        $this->assertSame(17, Role::count());
        $this->assertEqualsCanonicalizing(
            Roles::all(),
            Role::pluck('name')->all()
        );

        $superAdmin = Role::findByName(Roles::SUPER_ADMIN);
        $this->assertSame(Permission::count(), $superAdmin->permissions()->count());

        $admin = Role::findByName(Roles::ADMIN);
        $this->assertFalse($admin->hasPermissionTo('roles.manage'));
        $this->assertFalse($admin->hasPermissionTo('permissions.manage'));
        $this->assertTrue($admin->hasPermissionTo('users.suspend'));

        $this->assertDatabaseCount('users', 0); // no fake users seeded
    }

    public function test_admin_cannot_assign_privileged_roles(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        $student = $this->makeUser(Roles::STUDENT);

        $this->actingAs($admin)
            ->put(route('admin.users.roles.update', $student), [
                'roles' => [Roles::STUDENT, Roles::SUPER_ADMIN],
            ])->assertForbidden();

        $this->actingAs($admin)
            ->put(route('admin.users.roles.update', $student), [
                'roles' => [Roles::ADMIN],
            ])->assertForbidden();

        $this->assertSame([Roles::STUDENT], $student->fresh()->getRoleNames()->all());

        // Non-privileged assignment works and is audited.
        $this->actingAs($admin)
            ->put(route('admin.users.roles.update', $student), [
                'roles' => [Roles::STUDENT, Roles::EXTERNAL_TEACHER],
            ])->assertSessionHas('success');

        $this->assertTrue($student->fresh()->hasRole(Roles::EXTERNAL_TEACHER));
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'user.roles-updated',
            'auditable_id' => $student->id,
        ]);
    }

    public function test_admin_cannot_edit_or_suspend_privileged_accounts_or_self(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        $superAdmin = $this->makeUser(Roles::SUPER_ADMIN);
        $otherAdmin = $this->makeUser(Roles::ADMIN);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $superAdmin), [
                'name' => 'Hacked', 'email' => $superAdmin->email,
            ])->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $superAdmin), ['reason' => 'test'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $otherAdmin), ['reason' => 'test'])
            ->assertForbidden();

        // Nobody suspends themselves — not even Super Admin.
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $admin), ['reason' => 'test'])
            ->assertForbidden();
        $this->actingAs($superAdmin)
            ->post(route('admin.users.suspend', $superAdmin), ['reason' => 'test'])
            ->assertForbidden();
    }

    public function test_super_admin_can_assign_roles_but_not_remove_own_super_admin(): void
    {
        $superAdmin = $this->makeUser(Roles::SUPER_ADMIN);
        $student = $this->makeUser(Roles::STUDENT);

        $this->actingAs($superAdmin)
            ->put(route('admin.users.roles.update', $student), [
                'roles' => [Roles::ADMIN],
            ])->assertSessionHas('success');
        $this->assertTrue($student->fresh()->hasRole(Roles::ADMIN));

        $this->actingAs($superAdmin)
            ->put(route('admin.users.roles.update', $superAdmin), [
                'roles' => [Roles::STUDENT],
            ])->assertSessionHasErrors('roles');
        $this->assertTrue($superAdmin->fresh()->hasRole(Roles::SUPER_ADMIN));
    }

    public function test_suspend_and_activate_user_with_audit(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        $student = $this->makeUser(Roles::STUDENT);

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $student), ['reason' => 'Policy violation'])
            ->assertSessionHas('success');

        $student->refresh();
        $this->assertTrue($student->isSuspended());
        $this->assertSame('Policy violation', $student->suspension_reason);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'user.suspended',
            'auditable_id' => $student->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.activate', $student))
            ->assertSessionHas('success');
        $this->assertFalse($student->fresh()->isSuspended());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.activated']);
    }

    public function test_role_and_permission_management_is_super_admin_only(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        $superAdmin = $this->makeUser(Roles::SUPER_ADMIN);

        // Admin can view but not manage.
        $this->actingAs($admin)->get('/admin/roles')->assertOk();
        $this->actingAs($admin)->get('/admin/permissions')->assertOk();
        $this->actingAs($admin)
            ->post(route('admin.roles.store'), ['name' => 'Custom Role', 'permissions' => []])
            ->assertForbidden();
        $this->actingAs($admin)
            ->post(route('admin.permissions.store'), ['name' => 'reports.export'])
            ->assertForbidden();

        $studentRole = Role::findByName(Roles::STUDENT);
        $this->actingAs($admin)
            ->put(route('admin.roles.update', $studentRole), ['permissions' => []])
            ->assertForbidden();

        // Super Admin manages roles/permissions.
        $this->actingAs($superAdmin)
            ->post(route('admin.permissions.store'), ['name' => 'reports.export'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('permissions', ['name' => 'reports.export']);

        $this->actingAs($superAdmin)
            ->post(route('admin.roles.store'), [
                'name' => 'Exam Coordinator',
                'permissions' => ['profile.manage', 'reports.export'],
            ])->assertSessionHas('success');
        $this->assertTrue(Role::findByName('Exam Coordinator')->hasPermissionTo('reports.export'));

        // System roles/permissions cannot be deleted; Super Admin role locked.
        $this->actingAs($superAdmin)
            ->delete(route('admin.roles.destroy', $studentRole))
            ->assertSessionHasErrors('role');
        $this->assertDatabaseHas('roles', ['name' => Roles::STUDENT]);

        $systemPermission = Permission::findByName('users.view');
        $this->actingAs($superAdmin)
            ->delete(route('admin.permissions.destroy', $systemPermission))
            ->assertSessionHasErrors('permission');

        $superRole = Role::findByName(Roles::SUPER_ADMIN);
        $this->actingAs($superAdmin)
            ->put(route('admin.roles.update', $superRole), ['permissions' => []])
            ->assertSessionHasErrors('permissions');
    }

    public function test_admin_can_create_user_with_roles(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'New Teacher',
            'email' => 'teacher@example.com',
            'password' => 'Password1',
            'roles' => [Roles::EXTERNAL_TEACHER],
        ])->assertRedirect();

        $created = User::where('email', 'teacher@example.com')->firstOrFail();
        $this->assertTrue($created->hasRole(Roles::EXTERNAL_TEACHER));
        $this->assertNull($created->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created']);

        // Admin still cannot create a Super Admin.
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Sneaky',
            'email' => 'sneaky@example.com',
            'password' => 'Password1',
            'roles' => [Roles::SUPER_ADMIN],
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
    }

    public function test_audit_log_page_requires_permission(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        $student = $this->makeUser(Roles::STUDENT);

        AuditLog::create(['actor_id' => $admin->id, 'action' => 'user.suspended']);

        $this->actingAs($admin)->get('/admin/audit-logs')->assertOk();
        $this->actingAs($student)->get('/admin/audit-logs')->assertForbidden();
    }
}
