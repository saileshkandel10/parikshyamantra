<?php
namespace App\Domain\Analytics;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\FinancialTransaction;
use App\Models\LearningActivity;
use App\Models\LoginHistory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\User;

/** Platform analytics for central admin. Revenue rows are finance-gated by caller. */
class AdminAnalyticsService
{
    public function overview(?int $days = 30, bool $withRevenue = false): array
    {
        $days = $days ?: 30;
        $since = now()->subDays($days);

        $activeUsers = fn (int $d) => collect([
            LoginHistory::where('created_at', '>=', now()->subDays($d))->pluck('user_id'),
            LearningActivity::where('occurred_at', '>=', now()->subDays($d))->pluck('user_id'),
        ])->flatten()->filter()->unique()->count();

        $registrations = User::where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r) => ['date' => $r->d, 'count' => (int) $r->c])->all();

        $attempts = ExamAttempt::whereIn('status', ['submitted', 'auto_submitted'])
            ->where('submitted_at', '>=', $since);
        $started = ExamAttempt::where('started_at', '>=', $since)->count();
        $attemptsTrend = (clone $attempts)->selectRaw('DATE(submitted_at) as d, COUNT(*) as c, AVG(percentage) as avg_score')
            ->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r) => ['date' => $r->d, 'count' => (int) $r->c,
                'avg_score' => $r->avg_score !== null ? round((float) $r->avg_score, 1) : null])->all();

        $topCourses = Course::withCount('enrollments')->orderByDesc('enrollments_count')->limit(10)->get()
            ->map(fn (Course $c) => ['id' => $c->id, 'title' => $c->title_en, 'status' => $c->status,
                'enrollments' => $c->enrollments_count,
                'sales' => OrderItem::where('item_type', 'course')->where('item_id', $c->id)
                    ->whereHas('order', fn ($q) => $q->where('status', 'paid'))->count(),
                'avg_progress' => ($v = Enrollment::where('course_id', $c->id)->avg('progress_percent')) !== null
                    ? round((float) $v, 1) : null])->all();

        $teacherIds = Course::whereNotNull('teacher_id')->pluck('teacher_id')
            ->merge(Course::whereNotNull('owner_user_id')->pluck('owner_user_id'))->unique();
        $teachers = User::whereIn('id', $teacherIds ?: [0])->get()->map(function (User $t) {
            $courseIds = Course::where(fn ($q) => $q->where('teacher_id', $t->id)->orWhere('owner_user_id', $t->id))->pluck('id');
            return ['id' => $t->id, 'name' => $t->name, 'courses' => $courseIds->count(),
                'enrollments' => Enrollment::whereIn('course_id', $courseIds ?: [0])->count(),
                'avg_progress' => ($v = Enrollment::whereIn('course_id', $courseIds ?: [0])->avg('progress_percent')) !== null
                    ? round((float) $v, 1) : null,
                'earnings' => round((float) FinancialTransaction::where('beneficiary_user_id', $t->id)
                    ->whereIn('type', ['teacher_earning', 'assistant_compensation'])->sum('amount'), 2)];
        })->sortByDesc('enrollments')->take(10)->values()->all();

        $institutions = Organization::orderBy('name')->limit(50)->get()->map(fn (Organization $o) => [
            'id' => $o->id, 'name' => $o->name, 'verification_status' => $o->verification_status ?? null,
            'students' => $o->studentMembers()->count(), 'teachers' => $o->teacherMembers()->count(),
            'groups' => $o->groups()->count(),
            'subscription' => OrganizationSubscription::where('organization_id', $o->id)
                ->whereIn('status', ['active', 'trial'])->latest()->value('status'),
        ])->all();

        $data = [
            'range_days' => $days,
            'summary' => [
                'users' => User::count(),
                'dau' => $activeUsers(1), 'wau' => $activeUsers(7), 'mau' => $activeUsers(30),
                'new_users' => User::where('created_at', '>=', $since)->count(),
                'courses' => Course::count(),
                'enrollments' => Enrollment::count(),
                'attempts' => (clone $attempts)->count(),
                'exam_completion_rate' => $started ? round((clone $attempts)->count() / $started * 100, 1) : null,
                'avg_score' => ($v = (clone $attempts)->avg('percentage')) !== null ? round((float) $v, 1) : null,
                'institutions' => Organization::count(),
            ],
            'registrations_trend' => $registrations,
            'attempts_trend' => $attemptsTrend,
            'top_courses' => $topCourses,
            'teachers' => $teachers,
            'institutions' => $institutions,
            'revenue' => null,
        ];

        if ($withRevenue) {
            $paid = Order::where('status', 'paid')->where('paid_at', '>=', $since);
            $data['revenue'] = [
                'total' => round((float) (clone $paid)->sum('total'), 2),
                'orders' => (clone $paid)->count(),
                'trend' => (clone $paid)->selectRaw('DATE(paid_at) as d, SUM(total) as total, COUNT(*) as c')
                    ->groupBy('d')->orderBy('d')->get()
                    ->map(fn ($r) => ['date' => $r->d, 'total' => round((float) $r->total, 2), 'orders' => (int) $r->c])->all(),
                'by_product_type' => OrderItem::whereHas('order', fn ($q) => $q->where('status', 'paid')->where('paid_at', '>=', $since))
                    ->selectRaw('item_type, COUNT(*) as c, SUM(total) as total')->groupBy('item_type')->get()
                    ->map(fn ($r) => ['type' => $r->item_type, 'count' => (int) $r->c, 'total' => round((float) $r->total, 2)])->all(),
                'platform_commission' => round((float) FinancialTransaction::where('type', 'platform_commission')
                    ->where('created_at', '>=', $since)->sum('amount'), 2),
            ];
        }
        return $data;
    }
}
