<?php
namespace App\Http\Controllers\Marketplace;

use App\Domain\Marketplace\EarningsService;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\FinancialTransaction;
use App\Models\PayoutRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/**
 * Teacher earnings + payout requests. A teacher only ever sees ledger
 * rows where they are the beneficiary — never another teacher's rows,
 * balances or per-course totals for other instructors.
 */
class EarningsController extends Controller
{
    public function __construct(private EarningsService $earnings) {}

    public function index(Request $r)
    {
        abort_unless($r->user()->can('earnings.view'), 403);
        $user = $r->user();
        $transactions = FinancialTransaction::where('beneficiary_user_id', $user->id)
            ->with('course:id,title_en')
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))
            ->latest('id')->paginate(20)->withQueryString();
        $transactions->getCollection()->transform(fn ($t) => [
            'id' => $t->id, 'type' => $t->type, 'amount' => (float) $t->amount,
            'gross_amount' => (float) $t->gross_amount, 'currency' => $t->currency,
            'status' => $t->effectiveStatus(), 'available_at' => $t->available_at?->toIso8601String(),
            'reference' => $t->reference, 'course' => $t->course?->only(['id','title_en']),
            'created_at' => $t->created_at?->toIso8601String(),
        ]);

        // Per-course breakdown of ONLY this teacher's share.
        $byCourse = FinancialTransaction::where('beneficiary_user_id', $user->id)
            ->whereIn('type', ['teacher_earning','assistant_compensation'])
            ->selectRaw('course_id, SUM(amount) as total, COUNT(*) as sales')
            ->groupBy('course_id')->get()
            ->map(fn ($row) => [
                'course' => Course::find($row->course_id)?->only(['id','title_en']),
                'total' => round((float) $row->total, 2), 'sales' => (int) $row->sales,
            ])->values();

        $sales = \App\Models\OrderItem::where('seller_teacher_id', $user->id)
            ->whereHas('order', fn ($q) => $q->whereIn('status', ['paid','partially_refunded']))
            ->with('order:id,order_number,status,paid_at')->latest('id')->limit(20)->get()
            ->map(fn ($i) => ['id' => $i->id, 'title' => $i->title_snapshot, 'type' => $i->item_type,
                'total' => (float) $i->total, 'order_number' => $i->order?->order_number,
                'refunded' => (bool) $i->refunded_at,
                'paid_at' => $i->order?->paid_at?->toIso8601String()])->values();

        return Inertia::render('Teacher/Earnings', [
            'sales' => $sales,
            'balances' => $this->earnings->balances($user),
            'transactions' => $transactions,
            'byCourse' => $byCourse,
            'payoutMinimum' => (float) config('marketplace.payout_minimum', 500),
            'refundWindowDays' => $this->earnings->refundWindowDays(),
            'filters' => $r->only(['type']),
        ]);
    }

    public function payouts(Request $r)
    {
        abort_unless($r->user()->can('payouts.request') || $r->user()->can('earnings.view'), 403);
        $rows = PayoutRequest::where('user_id', $r->user()->id)->latest('id')
            ->paginate(15)->withQueryString();
        $rows->getCollection()->transform(fn ($p) => $this->serialize($p));
        return Inertia::render('Teacher/Payouts', [
            'payouts' => $rows,
            'balances' => $this->earnings->balances($r->user()),
            'payoutMinimum' => (float) config('marketplace.payout_minimum', 500),
        ]);
    }

    public function storePayout(Request $r)
    {
        abort_unless($r->user()->can('payouts.request'), 403);
        $data = $r->validate([
            'amount' => 'required|numeric|min:1',
            'method' => 'required|in:bank,esewa,khalti',
            'account_name' => 'required|string|max:255',
            'account_number' => 'required|string|max:64',
        ]);
        try {
            $this->earnings->requestPayout($r->user(), $data);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        return back()->with('success', 'Payout requested. Finance will review it.');
    }

    public function serialize(PayoutRequest $p): array
    {
        return ['id' => $p->id, 'amount' => (float) $p->amount, 'currency' => $p->currency,
            'method' => $p->method, 'account_name' => $p->account_name,
            'account_masked' => $p->maskedAccount(), 'status' => $p->status,
            'notes' => $p->notes,
            'requested_at' => $p->requested_at?->toIso8601String(),
            'processed_at' => $p->processed_at?->toIso8601String(),
            'user' => $p->user?->only(['id','name','email'])];
    }
}
