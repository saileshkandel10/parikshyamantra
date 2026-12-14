<?php

namespace App\Domain\Identity;

/**
 * Canonical permission catalogue and the default role -> permission matrix.
 * Seeded idempotently by RolePermissionSeeder; documented in docs/IDENTITY.md.
 *
 * Phase 3 added directory.view/manage/delete for the examination
 * directory (see docs/EXAMINATION-DIRECTORY.md). Domain capability
 * permissions (examinations.*, questions.*, courses.*,
 * content.*, finance.*, support.*, analytics.*, marketplace.*) are
 * permission placeholders only in Phase 2 — the features arrive in later
 * phases and will authorize against these names.
 */
final class PermissionMatrix
{
    /** @return list<string> */
    public static function permissions(): array
    {
        return [
            'profile.manage',
            'users.view',
            'users.create',
            'users.update',
            'users.suspend',
            'users.assign-roles',
            'roles.view',
            'roles.manage',
            'permissions.view',
            'permissions.manage',
            'teacher-applications.review',
            'institution-applications.review',
            'organizations.view',
            'organizations.manage',
            'audit.view',
            // Examination directory (Phase 3).
            'directory.view',
            'directory.manage',
            'directory.delete',
            // Domain capability placeholders (features in later phases).
            'examinations.view',
            'examinations.manage',
            // Question bank (Phase 4).
            'questions.view',
            'questions.create',
            'questions.update',
            'questions.delete',
            'questions.review',
            'questions.publish',
            'questions.import',
            'questions.export',
            'questions.assign-reviewer',
            'courses.view','courses.manage','materials.view','materials.manage','certificates.view','certificates.manage','orders.view',
            'content.manage','content.view','content.create','content.edit','content.review','content.publish','communication.manage',
            'finance.view',
            'finance.manage',
            'support.manage',
            'analytics.view',
            'marketplace.manage',
            // Examination engine (Phase 5).
            'tests.view','tests.create','tests.update','tests.delete','tests.review','tests.publish','tests.attempt','tests.results.view','tests.reevaluate.manage',
            // Marketplace / LMS (Phase 7). finance.manage already exists above.
            'courses.review','courses.publish','live-classes.manage','assignments.manage','assignments.grade','earnings.view','payouts.request','ai.use','ai.generate-questions','payouts.manage','commission.manage',
            // Multi-institution management (Phase 8).
            'institutions.view','institutions.manage','institutions.verify','subscriptions.manage','invoices.manage',
            // Commerce & finance (Phase 9). finance.view/manage exist above.
            'finance.verify','finance.refund','finance.settings','finance.reports',
            // Analytics & AI learning (Phase 11). analytics.view exists above.
            'ai.use','ai.generate-questions','ai.manage',
        ];
    }

    /**
     * Default permissions per role. Super Admin receives every permission
     * (and a Gate::before bypass); Admin receives everything except
     * role/permission management, which is Super-Admin-only.
     *
     * @return array<string, list<string>>
     */
    public static function rolePermissions(): array
    {
        $all = self::permissions();

        return [
            Roles::SUPER_ADMIN => $all,
            Roles::ADMIN => array_values(array_diff($all, ['roles.manage', 'permissions.manage'])),
            Roles::ACADEMIC_MANAGER => [
                'profile.manage', 'users.view', 'organizations.view',
                'teacher-applications.review', 'institution-applications.review',
                'examinations.view', 'examinations.manage', 'directory.view', 'directory.manage',
                'directory.delete', 'questions.view', 'questions.create', 'questions.update', 'questions.delete',
                'questions.review', 'questions.publish', 'questions.import', 'questions.export', 'questions.assign-reviewer',
                'courses.view','courses.manage','materials.view','materials.manage','content.view','content.create','content.edit','content.review','content.publish','communication.manage','certificates.view','certificates.manage','orders.view', 'analytics.view', 'tests.view','tests.create','tests.update','tests.delete','tests.review','tests.publish','tests.results.view','tests.reevaluate.manage',
                'courses.review','courses.publish','live-classes.manage','assignments.manage','assignments.grade','earnings.view',
                'institutions.view','institutions.verify','ai.use','ai.generate-questions',
            ],
            Roles::EXAMINATION_MANAGER => [
                'profile.manage', 'users.view', 'examinations.view', 'examinations.manage',
                'directory.view', 'directory.manage', 'directory.delete',
                'questions.view', 'questions.create', 'questions.update', 'questions.delete', 'questions.review',
                'questions.publish', 'questions.import', 'questions.export', 'questions.assign-reviewer', 'analytics.view','courses.view','materials.view','certificates.view','content.view','content.create','content.edit', 'tests.view','tests.create','tests.update','tests.delete','tests.review','tests.publish','tests.results.view','tests.reevaluate.manage','courses.review','ai.use','ai.generate-questions',
            ],
            Roles::QUESTION_REVIEWER => [
                'profile.manage', 'examinations.view', 'directory.view', 'questions.review', 'tests.review',
            ],
            Roles::INTERNAL_TEACHER => [
                'profile.manage', 'examinations.view', 'questions.create', 'questions.update', 'questions.delete',
                'questions.import', 'questions.export', 'courses.view','courses.manage','materials.view','materials.manage','content.view','content.create','content.edit', 'tests.create','tests.update','tests.delete','tests.publish','tests.results.view', 'live-classes.manage','assignments.manage','assignments.grade','earnings.view','payouts.request','ai.use','ai.generate-questions',
            ],
            Roles::EXTERNAL_TEACHER => [
                'profile.manage', 'questions.create', 'questions.update', 'questions.delete',
                'questions.import', 'questions.export', 'courses.view','courses.manage','materials.view','materials.manage','content.view','content.create','content.edit',
                'tests.create','tests.update','tests.delete','tests.publish','tests.results.view', 'live-classes.manage','assignments.manage','assignments.grade','earnings.view','payouts.request','ai.use','ai.generate-questions',
            ],
            Roles::ASSISTANT_TEACHER => [
                'profile.manage', 'questions.create', 'questions.update', 'questions.delete',
                'questions.import', 'questions.export', 'courses.view','courses.manage','materials.view','materials.manage','content.view','content.create','content.edit',
                'tests.create','tests.update','tests.delete','tests.results.view','assignments.grade','earnings.view','payouts.request','ai.use','ai.generate-questions',
            ],
            Roles::STUDENT => [
                'profile.manage', 'tests.attempt', 'tests.results.view','courses.view','materials.view','certificates.view','ai.use',
            ],
            // Institution managers build organization tests via the
            // shared builder (Phase 8); org permission tests.manage
            // additionally gates the institution portal.
            Roles::INSTITUTION_OWNER => [
                'profile.manage', 'organizations.view', 'organizations.manage', 'analytics.view','institutions.view',
                'questions.create', 'questions.update', 'tests.create', 'tests.update', 'tests.delete', 'tests.results.view',
            ],
            Roles::INSTITUTION_ADMIN => [
                'profile.manage', 'organizations.view', 'organizations.manage',
                'questions.create', 'questions.update', 'tests.create', 'tests.update', 'tests.delete', 'tests.results.view',
            ],
            Roles::INSTITUTION_STAFF => [
                'profile.manage', 'organizations.view',
            ],
            Roles::ACCOUNTANT => [
                'profile.manage', 'users.view', 'organizations.view', 'finance.view', 'finance.manage','orders.view','payouts.manage','commission.manage','earnings.view',
                'institutions.view','subscriptions.manage','invoices.manage','finance.verify','finance.reports',
            ],
            Roles::SUPPORT_AGENT => [
                'profile.manage', 'users.view', 'organizations.view', 'support.manage',
            ],
            Roles::CONTENT_EDITOR => [
                'profile.manage', 'directory.view', 'content.manage','content.view','content.create','content.edit','courses.view','materials.view','materials.manage', 'questions.create', 'questions.update',
                'questions.delete', 'questions.import', 'questions.export',
            ],
            // Guest teacher: creates own courses; publication still needs
            // academic approval (no courses.publish / courses.review).
            Roles::GUEST_TEACHER => [
                'profile.manage', 'questions.create', 'questions.update', 'questions.delete',
                'questions.import', 'questions.export', 'courses.view','courses.manage','materials.view','materials.manage','content.view','content.create','content.edit',
                'tests.create','tests.update','tests.delete','tests.results.view',
                'live-classes.manage','assignments.manage','assignments.grade','earnings.view','payouts.request','ai.use','ai.generate-questions',
            ],
            // Academic reviewer: appointed by admin; reviews courses,
            // questions and tests. No earnings/finance access.
            Roles::ACADEMIC_REVIEWER => [
                'profile.manage', 'directory.view', 'examinations.view',
                'questions.view','questions.review','tests.view','tests.review',
                'courses.view','courses.review','courses.publish','materials.view','certificates.view','content.view','content.review','ai.use',
            ],
        ];
    }

    public static function isSystem(string $name): bool
    {
        return in_array($name, self::permissions(), true);
    }
}
