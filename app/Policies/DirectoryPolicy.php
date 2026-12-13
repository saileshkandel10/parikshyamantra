<?php

namespace App\Policies;

use App\Domain\Examination\DirectoryModules;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Authorization for all 10 examination-directory modules (Phase 3).
 * Registered for every directory model in AppServiceProvider; the module
 * key is passed as an extra authorize() argument.
 *
 * - directory.view   → see lists/details (Academic/Examination Manager,
 *                      Question Reviewer, Content Editor; Admin/Super Admin)
 * - directory.manage → create/update/toggle/bulk activate-deactivate
 *                      (Academic/Examination Manager; Admin/Super Admin)
 * - content.manage   → additionally lets Content Editors manage the
 *                      syllabus-content modules (subjects, topics,
 *                      subtopics, syllabus items, references) only
 * - directory.delete → soft delete / restore / bulk delete-restore
 * - force delete     → Super Admin only (checked explicitly in controller,
 *                      because Gate::before bypasses policies for them)
 */
class DirectoryPolicy
{
    public function viewAny(User $actor, string $module): bool
    {
        return $actor->can('directory.view');
    }

    public function view(User $actor, Model $record, string $module): bool
    {
        return $actor->can('directory.view');
    }

    public function create(User $actor, string $module): bool
    {
        return $this->canManage($actor, $module);
    }

    public function update(User $actor, Model $record, string $module): bool
    {
        return $this->canManage($actor, $module);
    }

    public function delete(User $actor, Model $record, string $module): bool
    {
        return $this->canDelete($actor, $module);
    }

    public function restore(User $actor, Model $record, string $module): bool
    {
        return $this->canDelete($actor, $module);
    }

    public function bulk(User $actor, string $module, string $action): bool
    {
        return in_array($action, ['delete', 'restore'], true)
            ? $this->canDelete($actor, $module)
            : $this->canManage($actor, $module);
    }

    public function canManage(User $actor, string $module): bool
    {
        if ($actor->can('directory.manage')) {
            return true;
        }

        return DirectoryModules::isContentModule($module) && $actor->can('content.manage');
    }

    public function canDelete(User $actor, string $module): bool
    {
        if ($actor->can('directory.delete')) {
            return true;
        }

        return DirectoryModules::isContentModule($module) && $actor->can('content.manage');
    }
}
