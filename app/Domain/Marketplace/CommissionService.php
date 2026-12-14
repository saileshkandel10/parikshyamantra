<?php
namespace App\Domain\Marketplace;

use App\Models\CommissionRule;
use App\Models\Course;

/**
 * Commission resolution (Phase 7).
 *
 * Priority: course-specific rule > course-owner-teacher-specific rule
 * > platform default (seeded 30% platform / 70% teacher pool).
 * Only active rules inside their effective window apply; newest wins
 * within a scope.
 *
 * Split formula for a gross amount G:
 *   platform   = round(G * platform_share_percent / 100, 2)
 *   assistant pool (only when the rule sets assistant_share_percent
 *     AND the course has active assistants):
 *               = round(G * assistant_share_percent / 100, 2),
 *                 split among assistants by their revenue_share_percent
 *                 (equal split when shares are all zero)
 *   teacher pool = G - platform - assistant pool, split among active
 *     owner/co-instructors by revenue_share_percent (equal when zero).
 *     When no assistant pool applies, assistants instead share the
 *     teacher pool by their revenue_share_percent like everyone else.
 * Rounding: every share is rounded to paisa (2dp); the final remainder
 * is assigned to the platform row so splits always sum exactly to G.
 */
class CommissionService
{
    public function resolveRule(Course $course): ?CommissionRule
    {
        $candidates = CommissionRule::where('is_active', true)
            ->where(fn ($q) => $q
                ->where(fn ($x) => $x->where('scope', 'course')->where('course_id', $course->id))
                ->orWhere(fn ($x) => $x->where('scope', 'teacher')
                    ->where('teacher_user_id', $course->owner_user_id ?? $course->teacher_id))
                ->orWhere('scope', 'platform'))
            ->latest('id')->get()
            ->filter(fn (CommissionRule $r) => $r->appliesOn());

        return $candidates->firstWhere('scope', 'course')
            ?? $candidates->firstWhere('scope', 'teacher')
            ?? $candidates->firstWhere('scope', 'platform');
    }

    /**
     * @return array{rule:?CommissionRule, platform_percent:float, assistant_percent:?float,
     *               platform_amount:float, splits:list<array{user_id:int, role:string, type:string, percent:float, amount:float}>}
     */
    public function split(Course $course, float $gross): array
    {
        $rule = $this->resolveRule($course);
        $platformPercent = $rule ? (float) $rule->platform_share_percent : 30.0;
        $assistantPercent = $rule?->assistant_share_percent !== null ? (float) $rule->assistant_share_percent : null;

        $instructors = $course->activeInstructors()->with('user:id,name')->get();
        $assistants = $instructors->where('instructor_role', 'assistant')->values();
        $teachers = $instructors->whereIn('instructor_role', ['owner', 'co_instructor'])->values();
        // Platform-owned course with no instructors: everything is platform.
        if ($instructors->isEmpty()) {
            return ['rule' => $rule, 'platform_percent' => 100.0, 'assistant_percent' => null,
                'platform_amount' => round($gross, 2), 'splits' => []];
        }

        $platformAmount = round($gross * $platformPercent / 100, 2);
        $splits = [];

        $assistantPool = 0.0;
        if ($assistantPercent !== null && $assistants->isNotEmpty() && $teachers->isNotEmpty()) {
            $assistantPool = round($gross * $assistantPercent / 100, 2);
            foreach ($this->distribute($assistants, $assistantPool) as $row) {
                $splits[] = [...$row, 'type' => 'assistant_compensation'];
            }
            $teacherPool = round($gross - $platformAmount - $assistantPool, 2);
            foreach ($this->distribute($teachers, $teacherPool) as $row) {
                $splits[] = [...$row, 'type' => 'teacher_earning'];
            }
        } else {
            $pool = round($gross - $platformAmount, 2);
            foreach ($this->distribute($instructors->values(), $pool) as $row) {
                $splits[] = [...$row, 'type' => $row['role'] === 'assistant'
                    ? 'assistant_compensation' : 'teacher_earning'];
            }
        }

        // Exact-sum guarantee: rounding remainder goes to the platform.
        $allocated = round($platformAmount + collect($splits)->sum('amount'), 2);
        $platformAmount = round($platformAmount + (round($gross, 2) - $allocated), 2);

        return ['rule' => $rule, 'platform_percent' => $platformPercent,
            'assistant_percent' => $assistantPercent,
            'platform_amount' => $platformAmount, 'splits' => $splits];
    }

    /** Distribute $pool by revenue_share_percent (equal split if all zero). */
    private function distribute($instructors, float $pool): array
    {
        $totalShare = (float) $instructors->sum('revenue_share_percent');
        $rows = [];
        $allocated = 0.0;
        foreach ($instructors as $i => $instructor) {
            $percent = $totalShare > 0
                ? (float) $instructor->revenue_share_percent / $totalShare * 100
                : 100 / max(1, $instructors->count());
            if ($i === $instructors->count() - 1) {
                $amount = round($pool - $allocated, 2); // last row absorbs rounding
            } else {
                $amount = round($pool * $percent / 100, 2);
                $allocated = round($allocated + $amount, 2);
            }
            $rows[] = ['user_id' => $instructor->user_id, 'role' => $instructor->instructor_role,
                'percent' => round($percent, 2), 'amount' => $amount];
        }
        return $rows;
    }
}
