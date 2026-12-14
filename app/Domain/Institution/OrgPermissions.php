<?php

namespace App\Domain\Institution;

/**
 * Organization-scoped permission registry (Phase 8).
 *
 * These keys live on organization_roles.permissions (JSON) and are
 * checked per-organization via User::hasOrgPermission(). They are NOT
 * global Spatie permissions: holding a key in organization A grants
 * nothing in organization B. Central Super Admin/Admin bypass is
 * documented in User::hasOrgPermission().
 */
final class OrgPermissions
{
    /** @return array<string,string> key => label */
    public static function catalogue(): array
    {
        return [
            'profile.view' => 'View institution profile',
            'profile.manage' => 'Edit institution profile',
            'profile.delete' => 'Delete institution (owner only)',
            'profile.transfer' => 'Transfer ownership (owner only)',
            'members.view' => 'View members',
            'members.manage' => 'Manage members',
            'roles.manage' => 'Manage institution roles',
            'students.view' => 'View students',
            'students.manage' => 'Manage students',
            'students.import' => 'Bulk import students',
            'groups.view' => 'View groups / batches',
            'groups.manage' => 'Manage groups / batches',
            'teachers.view' => 'View teachers',
            'teachers.assign' => 'Assign teachers',
            'courses.view' => 'View courses',
            'courses.assign' => 'Assign courses',
            'tests.view' => 'View institution tests',
            'tests.manage' => 'Manage institution tests',
            'tests.assign' => 'Assign tests',
            'schedules.view' => 'View schedules',
            'schedules.manage' => 'Manage schedules',
            'attendance.view' => 'View attendance',
            'attendance.mark' => 'Mark attendance',
            'analytics.view' => 'View analytics',
            'reports.view' => 'View reports',
            'reports.export' => 'Export reports',
            'subscription.view' => 'View subscription',
            'invoices.view' => 'View invoices',
            'invoices.pay' => 'Request / pay invoices',
            'self.view' => 'View own institution data (student)',
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    public static function isValid(string $key): bool
    {
        return array_key_exists($key, self::catalogue());
    }

    /**
     * System roles seeded for every organization.
     *
     * @return array<string, array{0:string,1:list<string>}> slug => [name, permissions]
     */
    public static function systemRoles(): array
    {
        $all = self::all();

        return [
            'owner' => ['Owner', $all],
            'admin' => ['Admin', array_values(array_diff($all, ['profile.delete', 'profile.transfer']))],
            'teacher' => ['Teacher', [
                'profile.view', 'members.view', 'students.view', 'groups.view',
                'teachers.view', 'courses.view', 'tests.view', 'tests.assign',
                'schedules.view', 'attendance.view', 'attendance.mark', 'analytics.view',
            ]],
            'staff' => ['Staff', [
                'profile.view', 'members.view', 'students.view', 'students.manage',
                'students.import', 'groups.view', 'groups.manage', 'teachers.view',
                'courses.view', 'tests.view', 'schedules.view', 'schedules.manage',
                'attendance.view', 'attendance.mark', 'reports.view',
            ]],
            'student' => ['Student', ['profile.view', 'schedules.view', 'self.view']],
        ];
    }
}
