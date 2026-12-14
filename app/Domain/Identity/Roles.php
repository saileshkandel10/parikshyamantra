<?php

namespace App\Domain\Identity;

/**
 * Canonical role names (exact display names are the Spatie role names).
 * A user may hold multiple roles simultaneously.
 */
final class Roles
{
    public const SUPER_ADMIN = 'Super Admin';
    public const ADMIN = 'Admin';
    public const ACADEMIC_MANAGER = 'Academic Manager';
    public const EXAMINATION_MANAGER = 'Examination Manager';
    public const QUESTION_REVIEWER = 'Question Reviewer';
    public const INTERNAL_TEACHER = 'Internal Teacher';
    public const EXTERNAL_TEACHER = 'External Teacher';
    public const ASSISTANT_TEACHER = 'Assistant Teacher';
    public const STUDENT = 'Student';
    public const INSTITUTION_OWNER = 'Institution Owner';
    public const INSTITUTION_ADMIN = 'Institution Admin';
    public const INSTITUTION_STAFF = 'Institution Staff';
    public const ACCOUNTANT = 'Accountant';
    public const SUPPORT_AGENT = 'Support Agent';
    public const CONTENT_EDITOR = 'Content Editor';
    public const GUEST_TEACHER = 'Guest Teacher';
    public const ACADEMIC_REVIEWER = 'Academic Reviewer';

    /** @return list<string> All 17 system roles, in display order. */
    public static function all(): array
    {
        return [
            self::SUPER_ADMIN,
            self::ADMIN,
            self::ACADEMIC_MANAGER,
            self::EXAMINATION_MANAGER,
            self::QUESTION_REVIEWER,
            self::INTERNAL_TEACHER,
            self::EXTERNAL_TEACHER,
            self::ASSISTANT_TEACHER,
            self::STUDENT,
            self::INSTITUTION_OWNER,
            self::INSTITUTION_ADMIN,
            self::INSTITUTION_STAFF,
            self::ACCOUNTANT,
            self::SUPPORT_AGENT,
            self::CONTENT_EDITOR,
            self::GUEST_TEACHER,
            self::ACADEMIC_REVIEWER,
        ];
    }

    /** Roles that may enter the central /admin portal. @return list<string> */
    public static function adminPortal(): array
    {
        return [
            self::SUPER_ADMIN,
            self::ADMIN,
            self::ACADEMIC_MANAGER,
            self::EXAMINATION_MANAGER,
            self::QUESTION_REVIEWER,
            self::ACCOUNTANT,
            self::SUPPORT_AGENT,
            self::CONTENT_EDITOR,
            self::ACADEMIC_REVIEWER,
        ];
    }

    /** @return list<string> */
    public static function teacherPortal(): array
    {
        return [self::INTERNAL_TEACHER, self::EXTERNAL_TEACHER, self::ASSISTANT_TEACHER, self::GUEST_TEACHER];
    }

    /** @return list<string> */
    public static function institutionPortal(): array
    {
        return [self::INSTITUTION_OWNER, self::INSTITUTION_ADMIN, self::INSTITUTION_STAFF];
    }

    /** Roles only a Super Admin may assign or remove. @return list<string> */
    public static function privileged(): array
    {
        return [self::SUPER_ADMIN, self::ADMIN];
    }

    /** Teacher profile type (Phase 7) -> Spatie role name. */
    public static function forTeacherType(string $type): ?string
    {
        return match ($type) {
            'internal' => self::INTERNAL_TEACHER,
            'external' => self::EXTERNAL_TEACHER,
            'guest' => self::GUEST_TEACHER,
            'assistant' => self::ASSISTANT_TEACHER,
            'academic_reviewer' => self::ACADEMIC_REVIEWER,
            default => null,
        };
    }

    /** @return list<string> */
    public static function teacherRoles(): array
    {
        return [self::INTERNAL_TEACHER, self::EXTERNAL_TEACHER, self::GUEST_TEACHER,
            self::ASSISTANT_TEACHER, self::ACADEMIC_REVIEWER];
    }

    public static function isSystem(string $name): bool
    {
        return in_array($name, self::all(), true);
    }
}
