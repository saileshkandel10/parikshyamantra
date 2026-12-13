<?php

namespace App\Policies;

use App\Domain\Identity\Roles;
use App\Models\Question;
use App\Models\QuestionPassage;
use App\Models\User;

/**
 * Question bank authorization (Phase 4).
 *
 * - questions.view (managers/admins) = platform scope.
 * - Teachers/content editors manage only their OWN questions.
 * - Question Reviewers act only on questions assigned to them.
 * - Organization visibility = active members of that organization only.
 * - Answer keys (is_correct, match pairing, numeric answer, explanation)
 *   are exposed only via canViewAnswerKey().
 */
class QuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('questions.view') || $user->can('questions.create') || $user->can('questions.review');
    }

    public function view(User $user, Question $question): bool
    {
        if ($user->isCentralAdmin() || $user->can('questions.view')) {
            return true;
        }
        if ($question->created_by === $user->id) {
            return true;
        }
        if ($user->can('questions.review') && $question->reviews()->where('reviewer_id', $user->id)->exists()) {
            return true;
        }

        return $question->visibility === 'organization'
            && $question->organization_id !== null
            && $user->belongsToOrganization($question->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->can('questions.create');
    }

    public function update(User $user, Question $question): bool
    {
        if (! $user->can('questions.update')) {
            return false;
        }

        return $question->created_by === $user->id || $user->can('questions.view');
    }

    public function delete(User $user, Question $question): bool
    {
        if (! $user->can('questions.delete')) {
            return false;
        }
        if ($user->can('questions.view')) {
            return true; // managers/admins
        }

        return $question->created_by === $user->id
            && in_array($question->status, ['draft', 'correction_requested', 'rejected'], true);
    }

    public function submit(User $user, Question $question): bool
    {
        return $this->update($user, $question)
            && in_array($question->status, ['draft', 'correction_requested', 'rejected'], true);
    }

    public function review(User $user, Question $question): bool
    {
        if (! $user->can('questions.review')) {
            return false;
        }
        if ($user->can('questions.view')) {
            return true; // managers/admins review any
        }

        return $question->reviews()->where('reviewer_id', $user->id)->exists();
    }

    public function publish(User $user, Question $question): bool
    {
        return $user->can('questions.publish') && $question->status === 'approved';
    }

    public function assignReviewer(User $user, Question $question): bool
    {
        return $user->can('questions.assign-reviewer');
    }

    public function comment(User $user, Question $question): bool
    {
        return $this->view($user, $question)
            && ($question->created_by === $user->id || $this->review($user, $question) || $user->can('questions.view'));
    }

    public function canViewAnswerKey(User $user, Question $question): bool
    {
        if ($user->isCentralAdmin() || $user->can('questions.view')) {
            return true;
        }
        if ($question->created_by === $user->id) {
            return true;
        }

        return $user->can('questions.review')
            && $question->reviews()->where('reviewer_id', $user->id)->exists();
    }

    public function import(User $user): bool
    {
        return $user->can('questions.import');
    }

    public function export(User $user): bool
    {
        return $user->can('questions.export');
    }

    // ---- Passages (shared policy file; registered for QuestionPassage) ----

    public function viewPassage(User $user, QuestionPassage $passage): bool
    {
        if ($user->isCentralAdmin() || $user->can('questions.view') || $passage->created_by === $user->id) {
            return true;
        }

        return $passage->organization_id !== null && $user->belongsToOrganization($passage->organization_id);
    }

    public function updatePassage(User $user, QuestionPassage $passage): bool
    {
        return $user->can('questions.update')
            && ($passage->created_by === $user->id || $user->can('questions.view'));
    }

    /** Roles eligible to be assigned as reviewers. @return list<string> */
    public static function reviewerRoles(): array
    {
        return [Roles::QUESTION_REVIEWER, Roles::ACADEMIC_MANAGER, Roles::EXAMINATION_MANAGER, Roles::ADMIN, Roles::SUPER_ADMIN];
    }
}
