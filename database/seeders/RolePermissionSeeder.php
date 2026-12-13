<?php

namespace Database\Seeders;

use App\Domain\Identity\PermissionMatrix;
use App\Domain\Identity\Roles;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent seeder for the 15 system roles and the permission matrix
 * (docs/IDENTITY.md). Safe to re-run: creates missing roles/permissions
 * and re-syncs each system role to the canonical matrix. Custom roles
 * and permissions created in the admin UI are left untouched.
 * No users are seeded.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionMatrix::permissions() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (PermissionMatrix::rolePermissions() as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }

        // Ensure every system role exists even if the matrix changes.
        foreach (Roles::all() as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
