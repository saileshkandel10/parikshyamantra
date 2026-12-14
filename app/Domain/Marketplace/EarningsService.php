<?php
namespace App\Domain\Marketplace;

use App\Domain\LMS\CourseProgressService;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\PayoutRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Immutable-ledger earnings (Phase 7). No checkout gateway yet: orders
 * are created/verified manually by admin/accountant, and this service
 * is the single hook that turns a paid course order into ledger rows.
 * Idempotent per order; refunds write reversal rows, never edits.
 */
class EarningsService
{
    public function __construct(
        private CommissionService $commission,
        private CourseProgressService $progress,
    ) {}

    public function refundWindowDays(): int
    {
        return (int) config('marketplace.refund_window_days', 7);
    }

    /** Mark order paid (idempotent), generate ledger splits, enroll student. */
    public function markOrderPaid(Order $order, ?User $actor = null): Order
    {
        // Phase 9: commerce orders (with items) go through PaymentService
        // so fulfillment, invoice and per-item ledger stay consistent.
        if ($order->items()->exists() && (float) $order->total > 0) {
            return app(\App\Domain\Finance\PaymentService::class)
                ->markPaid($order, 'manual', null, (float) $order->total,
                    $actor ? 'admin:'.$actor->id : 'system', null, $actor);
        }
        return DB::transaction(function () use ($order) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->status === 'paid') {
                return $order; // idempotent: no duplicate ledger rows
            }
            $order->forceFill(['status' => 'paid', 'paid_at' => $order->paid_at ?? now()])->save();

            if ($order->item_type === 'course') {
                $course = Course::find($order->item_id);
                if ($course) {
                    $this->generateSaleLedger($order, $course);
                    $student = $order->user;
                    if ($student) {
                        $enrollment = Enrollment::where('user_id', $student->id)
                            ->where('course_id', $course->id)->first();
                        if ($enrollment && $enrollment->status === 'cancelled') {
                            $enrollment->update(['status' => 'active', 'enrolled_at' => now()]);
                        } elseif (!$enrollment) {
                            $this->progress->enroll($student, $course, 'order');
                        }
                    }
                }
            }
            return $order->fresh();
        });
    }

    private function generateSaleLedger(Order $order, Course $course): void
    {
        if (FinancialTransaction::where('order_id', $order->id)->where('type', 'sale')->exists()) {
            return;
        }
        $gross = round((float) $order->amount, 2);
        $split = $this->commission->split($course, $gross);
        $availableAt = now()->addDays($this->refundWindowDays());
        $snapshot = [
            'rule_id' => $split['rule']?->id,
            'rule_scope' => $split['rule']?->scope,
            'platform_percent' => $split['platform_percent'],
            'assistant_percent' => $split['assistant_percent'],
            'splits' => $split['splits'],
        ];
        $base = ['course_id' => $course->id, 'order_id' => $order->id,
            'gross_amount' => $gross, 'currency' => $order->currency,
            'status' => 'pending', 'available_at' => $availableAt,
            'rule_snapshot' => $snapshot];

        FinancialTransaction::create([...$base, 'type' => 'sale', 'beneficiary_user_id' => null,
            'amount' => $gross, 'reference' => 'sale-order-'.$order->id]);
        FinancialTransaction::create([...$base, 'type' => 'platform_commission', 'beneficiary_user_id' => null,
            'amount' => $split['platform_amount'], 'reference' => 'commission-order-'.$order->id]);
        foreach ($split['splits'] as $row) {
            FinancialTransaction::create([...$base, 'type' => $row['type'],
                'beneficiary_user_id' => $row['user_id'], 'amount' => $row['amount'],
                'reference' => $row['type'].'-order-'.$order->id.'-user-'.$row['user_id'],
                'meta' => ['instructor_role' => $row['role'], 'pool_percent' => $row['percent']]]);
        }
    }

    /** Refund: reversal rows for every original row + enrollment cancelled. */
    public function refundOrder(Order $order, ?User $actor = null): Order
    {
        if ($order->items()->exists() && $actor) {
            $refund = \App\Models\RefundRequest::create([
                'order_id' => $order->id, 'user_id' => $order->user_id,
                'reason' => 'Admin refund', 'amount' => (float) ($order->total ?: $order->amount),
                'status' => 'requested']);
            app(\App\Domain\Finance\RefundService::class)->process($refund, $actor);
            return $order->fresh();
        }
        return DB::transaction(function () use ($order) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->status === 'refunded') return $order;
            if ($order->status !== 'paid') {
                throw new RuntimeException('Only a paid order can be refunded.');
            }
            $originals = FinancialTransaction::where('order_id', $order->id)
                ->whereIn('type', ['sale', 'platform_commission', 'teacher_earning', 'assistant_compensation'])
                ->get();
            foreach ($originals as $tx) {
                FinancialTransaction::firstOrCreate(
                    ['reference' => 'refund-'.$tx->reference],
                    ['type' => 'refund', 'beneficiary_user_id' => $tx->beneficiary_user_id,
                     'course_id' => $tx->course_id, 'order_id' => $order->id,
                     'gross_amount' => $tx->gross_amount, 'amount' => -1 * (float) $tx->amount,
                     'currency' => $tx->currency, 'status' => 'available', 'available_at' => now(),
                     'rule_snapshot' => $tx->rule_snapshot,
                     'meta' => ['reverses_reference' => $tx->reference, 'reverses_type' => $tx->type]]
                );
            }
            $order->forceFill(['status' => 'refunded'])->save();
            if ($order->item_type === 'course') {
                Enrollment::where('user_id', $order->user_id)->where('course_id', $order->item_id)
                    ->update(['status' => 'cancelled']);
            }
            return $order->fresh();
        });
    }

    /**
     * Balances derived ONLY from the ledger (beneficiary = this user).
     * available = matured earnings - refund debits - paid payouts
     *             - amounts reserved by requested/approved payout requests.
     */
    public function balances(User $user): array
    {
        $rows = FinancialTransaction::where('beneficiary_user_id', $user->id)
            ->whereIn('type', ['teacher_earning', 'assistant_compensation', 'refund', 'adjustment'])
            ->get();
        $pending = 0.0; $availableGross = 0.0;
        foreach ($rows as $tx) {
            if ($tx->effectiveStatus() === 'pending') $pending += (float) $tx->amount;
            else $availableGross += (float) $tx->amount;
        }
        $paidOut = (float) FinancialTransaction::where('beneficiary_user_id', $user->id)
            ->where('type', 'payout')->sum('amount'); // negative rows
        $reserved = (float) PayoutRequest::where('user_id', $user->id)
            ->whereIn('status', ['requested', 'approved'])->sum('amount');

        return [
            'pending' => round($pending, 2),
            'available' => round($availableGross + $paidOut - $reserved, 2),
            'paid_out' => round(abs($paidOut), 2),
            'reserved' => round($reserved, 2),
            'lifetime_earnings' => round($rows->whereIn('type', ['teacher_earning', 'assistant_compensation'])->sum('amount'), 2),
        ];
    }

    public function requestPayout(User $user, array $data): PayoutRequest
    {
        $min = (float) config('marketplace.payout_minimum', 500);
        return DB::transaction(function () use ($user, $data, $min) {
            // Serialize balance checks per user.
            User::lockForUpdate()->findOrFail($user->id);
            $amount = round((float) $data['amount'], 2);
            if ($amount < $min) {
                throw new RuntimeException('Minimum payout is NPR '.number_format($min, 2).'.');
            }
            if ($amount > $this->balances($user)['available']) {
                throw new RuntimeException('Payout amount exceeds your available balance.');
            }
            return PayoutRequest::create([
                'user_id' => $user->id, 'amount' => $amount, 'currency' => 'NPR',
                'method' => $data['method'], 'account_name' => $data['account_name'],
                'account_number' => $data['account_number'],
                'account_last4' => substr(preg_replace('/\D/', '', $data['account_number']), -4),
                'status' => 'requested', 'requested_at' => now(),
            ]);
        });
    }

    /** Admin/accountant marks a payout paid: writes the ledger debit once. */
    public function markPayoutPaid(PayoutRequest $payout, User $actor): PayoutRequest
    {
        return DB::transaction(function () use ($payout, $actor) {
            $payout = PayoutRequest::lockForUpdate()->findOrFail($payout->id);
            if ($payout->status === 'paid') return $payout;
            if (!in_array($payout->status, ['requested', 'approved'], true)) {
                throw new RuntimeException('This payout request cannot be paid.');
            }
            FinancialTransaction::firstOrCreate(
                ['reference' => 'payout-request-'.$payout->id],
                ['type' => 'payout', 'beneficiary_user_id' => $payout->user_id,
                 'payout_request_id' => $payout->id, 'gross_amount' => $payout->amount,
                 'amount' => -1 * (float) $payout->amount, 'currency' => $payout->currency,
                 'status' => 'paid', 'available_at' => now(),
                 'meta' => ['method' => $payout->method, 'account_last4' => $payout->account_last4]]
            );
            $payout->forceFill(['status' => 'paid', 'reviewer_id' => $actor->id,
                'processed_at' => now()])->save();
            return $payout->fresh();
        });
    }
}
