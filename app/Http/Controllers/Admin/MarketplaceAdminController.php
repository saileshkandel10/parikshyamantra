<?php
namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Roles;
use App\Domain\Marketplace\CourseWorkflowService;
use App\Domain\Marketplace\EarningsService;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Marketplace\EarningsController;
use App\Models\CommissionRule;
use App\Models\Course;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\PayoutRequest;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/** Admin/accountant marketplace: course review, teachers, commission,
 *  manual orders, finance ledger, payout processing. */
class MarketplaceAdminController extends Controller
{
    public function __construct(private AuditLogger $audit, private EarningsService $earnings,
        private CourseWorkflowService $workflow) {}

    // ---------- course review queue ----------
    public function courseReviews(Request $r)
    {
        abort_unless($r->user()->can('courses.review') || $r->user()->can('courses.publish'), 403);
        $courses = Course::whereIn('status', ['submitted','under_review','approved'])
            ->with(['owner:id,name','teacher:id,name','examination:id,name_en','subject:id,name_en'])
            ->withCount(['lessons','sections','enrollments'])
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->oldest('submitted_at')->paginate(15)->withQueryString();
        $courses->getCollection()->transform(fn ($c) => [
            ...$c->only(['id','title_en','title_ne','status','access_type','price','currency','owner_type']),
            'owner' => ($c->owner ?? $c->teacher)?->only(['id','name']),
            'examination' => $c->examination?->only(['id','name_en']),
            'subject' => $c->subject?->only(['id','name_en']),
            'lessons_count' => $c->lessons_count, 'sections_count' => $c->sections_count,
            'enrollments_count' => $c->enrollments_count,
            'submitted_at' => $c->submitted_at?->toIso8601String(),
            'share_total' => $c->instructorShareTotal(),
            'problems' => $this->workflow->readinessProblems($c),
            'is_own' => $c->isOwner($r->user()),
        ]);
        return Inertia::render('Admin/CourseReviews', [
            'courses' => $courses, 'filters' => $r->only(['status']),
        ]);
    }

    // ---------- teachers ----------
    public function teachers(Request $r)
    {
        abort_unless($r->user()->can('teacher-applications.review') || $r->user()->isCentralAdmin(), 403);
        $profiles = TeacherProfile::with(['user:id,name,email','specializations.subject','specializations.category'])
            ->when($r->filled('teacher_type'), fn ($q) => $q->where('teacher_type', $r->teacher_type))
            ->when($r->filled('verification_status'), fn ($q) => $q->where('verification_status', $r->verification_status))
            ->latest('id')->paginate(15)->withQueryString();
        $profiles->getCollection()->transform(fn ($p) => [
            'id' => $p->id, 'slug' => $p->slug, 'teacher_type' => $p->teacher_type,
            'user' => $p->user?->only(['id','name','email']),
            'headline_en' => $p->headline_en, 'qualification' => $p->qualification,
            'experience_years' => $p->experience_years,
            'verification_status' => $p->verification_status, 'is_public' => (bool) $p->is_public,
            'specializations' => $p->specializations->map(fn ($s) =>
                $s->subject?->name_en ?? $s->category?->name_en)->filter()->values(),
        ]);
        return Inertia::render('Admin/Teachers', [
            'teachers' => $profiles, 'filters' => $r->only(['teacher_type','verification_status']),
        ]);
    }

    public function updateTeacher(Request $r, TeacherProfile $profile)
    {
        abort_unless($r->user()->can('teacher-applications.review') || $r->user()->isCentralAdmin(), 403);
        $data = $r->validate([
            'teacher_type' => 'sometimes|in:internal,external,guest,assistant,academic_reviewer',
            'verification_status' => 'sometimes|in:pending,verified,rejected,suspended',
            'is_public' => 'boolean',
        ]);
        $old = $profile->only(['teacher_type','verification_status']);
        if (isset($data['teacher_type']) && $data['teacher_type'] !== $profile->teacher_type) {
            $user = $profile->user;
            $oldRole = Roles::forTeacherType($profile->teacher_type);
            $newRole = Roles::forTeacherType($data['teacher_type']);
            if ($oldRole && $user->hasRole($oldRole)) $user->removeRole($oldRole);
            if ($newRole) $user->assignRole($newRole);
        }
        if (($data['verification_status'] ?? null) === 'verified') {
            $data['verified_at'] = now(); $data['verified_by'] = $r->user()->id;
        }
        $profile->update($data);
        $this->audit->log('teachers.updated', $r->user(), $profile, $old, $data);
        return back()->with('success', 'Teacher updated.');
    }

    // ---------- commission rules ----------
    public function commissionRules(Request $r)
    {
        abort_unless($r->user()->can('commission.manage') || $r->user()->can('finance.view'), 403);
        $rules = CommissionRule::with(['course:id,title_en','teacher:id,name,email','creator:id,name'])
            ->latest('id')->paginate(20)->withQueryString();
        return Inertia::render('Admin/CommissionRules', [
            'rules' => $rules,
            'courses' => Course::orderBy('title_en')->get(['id','title_en']),
            'canManage' => $r->user()->can('commission.manage'),
        ]);
    }

    private function validatedRule(Request $r): array
    {
        $data = $r->validate([
            'scope' => 'required|in:platform,course,teacher',
            'course_id' => 'nullable|exists:courses,id',
            'teacher_email' => 'nullable|email',
            'platform_share_percent' => 'required|numeric|min:0|max:100',
            'assistant_share_percent' => 'nullable|numeric|min:0|max:100',
            'effective_from' => 'nullable|date', 'effective_to' => 'nullable|date|after_or_equal:effective_from',
            'is_active' => 'boolean', 'notes' => 'nullable|string|max:2000',
        ]);
        if ($data['scope'] === 'course') abort_if(empty($data['course_id']), 422, 'Select a course.');
        if ($data['scope'] === 'teacher') {
            abort_if(empty($data['teacher_email']), 422, 'Enter the teacher email.');
            $teacher = User::where('email', $data['teacher_email'])->first();
            abort_unless($teacher, 422, 'No user with that email exists.');
            $data['teacher_user_id'] = $teacher->id;
        }
        if (($data['assistant_share_percent'] ?? 0) + $data['platform_share_percent'] > 100) {
            abort(422, 'Platform + assistant shares cannot exceed 100%.');
        }
        unset($data['teacher_email']);
        if ($data['scope'] !== 'course') $data['course_id'] = null;
        if ($data['scope'] !== 'teacher') $data['teacher_user_id'] = null;
        return $data;
    }

    public function storeCommissionRule(Request $r)
    {
        abort_unless($r->user()->can('commission.manage'), 403);
        $rule = CommissionRule::create([...$this->validatedRule($r), 'created_by' => $r->user()->id]);
        $this->audit->log('commission.rule_created', $r->user(), $rule, null, $rule->only(['scope','platform_share_percent']));
        return back()->with('success', 'Commission rule created.');
    }

    public function updateCommissionRule(Request $r, CommissionRule $rule)
    {
        abort_unless($r->user()->can('commission.manage'), 403);
        $rule->update($this->validatedRule($r));
        $this->audit->log('commission.rule_updated', $r->user(), $rule);
        return back()->with('success', 'Commission rule saved.');
    }

    public function destroyCommissionRule(Request $r, CommissionRule $rule)
    {
        abort_unless($r->user()->can('commission.manage'), 403);
        abort_if($rule->scope === 'platform'
            && CommissionRule::where('scope','platform')->where('is_active',true)->count() <= 1,
            422, 'Keep at least one active platform default rule.');
        $rule->delete();
        return back()->with('success', 'Commission rule deleted.');
    }

    // ---------- finance: transactions + manual orders ----------
    public function finance(Request $r)
    {
        abort_unless($r->user()->can('finance.view') || $r->user()->can('orders.view'), 403);
        $transactions = FinancialTransaction::with(['beneficiary:id,name','course:id,title_en','order:id,order_number'])
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))
            ->latest('id')->paginate(20)->withQueryString();
        $transactions->getCollection()->transform(fn ($t) => [
            'id' => $t->id, 'type' => $t->type, 'amount' => (float) $t->amount,
            'gross_amount' => (float) $t->gross_amount, 'currency' => $t->currency,
            'status' => $t->effectiveStatus(), 'reference' => $t->reference,
            'beneficiary' => $t->beneficiary?->only(['id','name']),
            'course' => $t->course?->only(['id','title_en']),
            'order_number' => $t->order?->order_number,
            'created_at' => $t->created_at?->toIso8601String(),
        ]);
        $orders = Order::with('user:id,name,email')
            ->when($r->filled('order_status'), fn ($q) => $q->where('status', $r->order_status))
            ->latest('id')->limit(30)->get()
            ->map(fn ($o) => ['id' => $o->id, 'order_number' => $o->order_number,
                'user' => $o->user?->only(['id','name','email']), 'item_type' => $o->item_type,
                'item_title' => $o->itemTitle(), 'amount' => (float) $o->amount,
                'currency' => $o->currency, 'status' => $o->status,
                'payment_method' => $o->payment_method,
                'paid_at' => $o->paid_at?->toIso8601String(),
                'created_at' => $o->created_at?->toIso8601String()])->values();

        return Inertia::render('Admin/Finance', [
            'transactions' => $transactions, 'orders' => $orders,
            'paidTotal' => (float) Order::where('status','paid')->sum('amount'),
            'platformCommissionTotal' => (float) FinancialTransaction::where('type','platform_commission')->sum('amount')
                + (float) FinancialTransaction::where('type','refund')
                    ->where('meta->reverses_type','platform_commission')->sum('amount'),
            'courses' => Course::orderBy('title_en')->get(['id','title_en','price','access_type']),
            'canManage' => $r->user()->can('finance.manage'),
            'filters' => $r->only(['type','order_status']),
        ]);
    }

    /** Manual order (no gateway yet): admin/accountant verified payment. */
    public function storeManualOrder(Request $r)
    {
        abort_unless($r->user()->can('finance.manage'), 403);
        $data = $r->validate([
            'email' => 'required|email', 'course_id' => 'required|exists:courses,id',
            'amount' => 'nullable|numeric|min:0',
            'payment_method' => 'required|in:bank,esewa,khalti,cash,manual',
            'mark_paid' => 'boolean',
        ]);
        $student = User::where('email', $data['email'])->first();
        abort_unless($student, 422, 'No user with that email exists.');
        $course = Course::findOrFail($data['course_id']);
        $order = Order::create([
            'user_id' => $student->id, 'item_type' => 'course', 'item_id' => $course->id,
            'amount' => $data['amount'] ?? $course->price ?? 0, 'currency' => $course->currency,
            'status' => 'pending', 'payment_method' => $data['payment_method'],
            'meta' => ['source' => 'manual', 'created_by' => $r->user()->id],
        ]);
        if (!empty($data['mark_paid'])) $this->earnings->markOrderPaid($order, $r->user());
        $this->audit->log('orders.manual_created', $r->user(), $order, null,
            ['amount' => $order->amount, 'paid' => !empty($data['mark_paid'])]);
        return back()->with('success', 'Manual order '.$order->order_number.' created'
            .(!empty($data['mark_paid']) ? ' and marked paid. Earnings generated, student enrolled.' : '.'));
    }

    public function markOrderPaid(Request $r, Order $order)
    {
        abort_unless($r->user()->can('finance.manage'), 403);
        $this->earnings->markOrderPaid($order, $r->user());
        $this->audit->log('orders.marked_paid', $r->user(), $order);
        return back()->with('success', 'Order marked paid. Earnings generated (idempotent).');
    }

    public function refundOrder(Request $r, Order $order)
    {
        abort_unless($r->user()->can('finance.manage'), 403);
        try {
            $this->earnings->refundOrder($order, $r->user());
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        $this->audit->log('orders.refunded', $r->user(), $order);
        return back()->with('success', 'Order refunded. Reversal ledger rows written, enrollment cancelled.');
    }

    // ---------- payouts ----------
    public function payouts(Request $r)
    {
        abort_unless($r->user()->can('payouts.manage') || $r->user()->can('finance.view'), 403);
        $rows = PayoutRequest::with('user:id,name,email')
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->latest('id')->paginate(20)->withQueryString();
        $serializer = app(EarningsController::class);
        $rows->getCollection()->transform(fn ($p) => $serializer->serialize($p));
        return Inertia::render('Admin/Payouts', [
            'payouts' => $rows, 'filters' => $r->only(['status']),
            'canManage' => $r->user()->can('payouts.manage'),
        ]);
    }

    public function reviewPayout(Request $r, PayoutRequest $payout)
    {
        abort_unless($r->user()->can('payouts.manage'), 403);
        $data = $r->validate(['action' => 'required|in:approve,reject,pay',
            'notes' => 'nullable|string|max:2000']);
        try {
            if ($data['action'] === 'pay') {
                $this->earnings->markPayoutPaid($payout, $r->user());
            } else {
                abort_unless(in_array($payout->status, ['requested','approved'], true), 422,
                    'This payout request is already processed.');
                $payout->update(['status' => $data['action'] === 'approve' ? 'approved' : 'rejected',
                    'reviewer_id' => $r->user()->id, 'notes' => $data['notes'] ?? $payout->notes,
                    'processed_at' => $data['action'] === 'reject' ? now() : null]);
            }
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        if ($data['notes'] ?? null) $payout->update(['notes' => $data['notes']]);
        $payout->user?->notify(new MarketplaceNotification('Payout '.str_replace('_',' ', $payout->fresh()->status),
            'Your payout request of NPR '.number_format((float) $payout->amount, 2)
                .' is now '.$payout->fresh()->status.'.', '/teacher/payouts'));
        $this->audit->log('payouts.'.$data['action'], $r->user(), $payout,
            null, ['amount' => $payout->amount, 'beneficiary_id' => $payout->user_id]);
        return back()->with('success', 'Payout '.$payout->fresh()->status.'.');
    }
}
