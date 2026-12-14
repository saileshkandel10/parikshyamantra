<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\ExamTest;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Visibility rules shared by the student API (mirrors the web portal). */
trait StudentQueries
{
    /**
     * Published tests the student may see: platform tests plus their
     * organizations' tests (assigned tests only when covered).
     */
    protected function visibleTests(User $user): Builder
    {
        $orgs = $user->activeOrganizations()->pluck('organizations.id');
        $groupIds = $user->studentGroups()->pluck('student_groups.id');

        return ExamTest::where('status', 'published')->whereNotNull('published_version_id')
            ->where(fn ($q) => $q->where('visibility', 'platform')
                ->orWhere(fn ($o) => $o->where('visibility', 'organization')->whereIn('organization_id', $orgs)))
            ->where(fn ($q) => $q->where('visibility', 'platform')->orWhereDoesntHave('assignments')
                ->orWhereHas('assignments', fn ($a) => $a->whereIn('organization_id', $orgs)
                    ->where(fn ($x) => $x->where(fn ($w) => $w->whereNull('user_id')->whereNull('student_group_id'))
                        ->orWhere('user_id', $user->id)
                        ->orWhereIn('student_group_id', $groupIds))));
    }

    /** Notices visible to this user (audience targeting, org isolation). */
    protected function visibleNotices(User $user): Builder
    {
        $orgIds = $user->activeOrganizations()->pluck('organizations.id');

        return Notice::publiclyVisible()->where(function ($x) use ($user, $orgIds) {
            $x->where('audience', 'all');
            if ($user->hasRole('Student')) {
                $x->orWhere('audience', 'students');
            }
            if ($user->hasAnyRole(['Internal Teacher', 'External Teacher', 'Assistant Teacher', 'Guest Teacher'])) {
                $x->orWhere('audience', 'teachers');
            }
            if ($user->hasAnyRole(['Institution Owner', 'Institution Admin', 'Institution Staff'])) {
                $x->orWhere('audience', 'institutions');
            }
            if ($orgIds->isNotEmpty()) {
                $x->orWhere(fn ($o) => $o->where('audience', 'organization')->whereIn('organization_id', $orgIds));
            }
            if ($user->isCentralAdmin()) {
                $x->orWhere('audience', 'organization');
            }
        });
    }
}
