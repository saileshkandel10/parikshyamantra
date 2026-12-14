<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Institution\InstitutionService;
use App\Http\Controllers\Controller;
use App\Models\InstitutionInvoice;
use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\SubscriptionPlan;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Central admin: institution verification, plans, invoices. */
class InstitutionAdminController extends Controller
{
    public function __construct(private InstitutionService $service, private AuditLogger $audit) {}

    public function institutions(Request $r): Response
    {
        abort_unless($r->user()->can('institutions.view'), 403);
        $orgs = Organization::with('owner:id,name,email')
            ->withCount('members')
            ->when($r->filled('search'), fn ($q) => $q->where(fn ($x) => $x
                ->where('name', 'like', '%'.$r->search.'%')
                ->orWhere('slug', 'like', '%'.$r->search.'%')
                ->orWhere('district', 'like', '%'.$r->search.'%')))
            ->when($r->filled('verification_status'),
                fn ($q) => $q->where('verification_status', $r->string('verification_status')))
            ->latest()->paginate(20)->withQueryString()
            ->through(fn (Organization $org) => [
                ...$org->only(['id', 'name', 'slug', 'type', 'status', 'district', 'province',
                    'verification_status', 'is_public', 'members_count']),
                'owner' => $org->owner?->only(['id', 'name', 'email']),
                'students' => $org->studentMembers()->count(),
                'teachers' => $org->teacherMembers()->count(),
                'subscription' => $org->currentSubscription()?->load('plan:id,name_en'),
            ]);

        return Inertia::render('Admin/Institutions/Index', [
            'organizations' => $orgs,
            'filters' => $r->only(['search', 'verification_status']),
            'canVerify' => $r->user()->can('institutions.verify'),
        ]);
    }

    public function verify(Request $r, Organization $organization): RedirectResponse
    {
        abort_unless($r->user()->can('institutions.verify'), 403);
        $data = $r->validate([
            'decision' => 'required|in:verified,rejected,suspended',
            'notes' => 'nullable|string|max:2000',
        ]);

        DB::transaction(function () use ($r, $organization, $data) {
            $organization->update([
                'verification_status' => $data['decision'],
                'status' => $data['decision'] === 'suspended' ? 'suspended' : 'active',
                'verified_at' => $data['decision'] === 'verified' ? now() : $organization->verified_at,
                'verified_by' => $r->user()->id,
                'is_public' => $data['decision'] === 'verified' ? true : $organization->is_public,
            ]);
            if ($data['decision'] === 'verified') {
                $this->service->ensureSystemRoles($organization);
                $this->service->assignFreeTrial($organization);
            }
        });

        $organization->owner?->notify(new MarketplaceNotification(
            'Institution verification update',
            "{$organization->name} is now {$data['decision']}.".(! empty($data['notes']) ? " Note: {$data['notes']}" : ''),
            route('institution.org.dashboard', $organization->slug)
        ));
        $this->audit->log('institution.'.$data['decision'], $r->user(), $organization, null, $data);

        return back()->with('success', "Institution marked {$data['decision']}.");
    }

    public function plans(Request $r): Response
    {
        abort_unless($r->user()->can('subscriptions.manage'), 403);

        return Inertia::render('Admin/Institutions/Plans', [
            'plans' => SubscriptionPlan::orderBy('sort_order')->get()
                ->map(fn ($p) => [...$p->toArray(),
                    'subscriptions_count' => $p->subscriptions()->count()]),
        ]);
    }

    public function storePlan(Request $r): RedirectResponse
    {
        abort_unless($r->user()->can('subscriptions.manage'), 403);
        $data = $this->validatePlan($r);
        $data['slug'] = $data['slug'] ?: Str::slug($data['name_en']);
        SubscriptionPlan::create($data);

        return back()->with('success', 'Subscription plan created.');
    }

    public function updatePlan(Request $r, SubscriptionPlan $plan): RedirectResponse
    {
        abort_unless($r->user()->can('subscriptions.manage'), 403);
        $plan->update($this->validatePlan($r, $plan));

        return back()->with('success', 'Subscription plan updated.');
    }

    private function validatePlan(Request $r, ?SubscriptionPlan $plan = null): array
    {
        $data = $r->validate([
            'name_en' => 'required|string|max:255',
            'name_ne' => 'nullable|string|max:255',
            'slug' => 'nullable|string|max:100|alpha_dash|unique:subscription_plans,slug,'.($plan?->id ?? 'NULL'),
            'price' => 'required|numeric|min:0',
            'duration_days' => 'required|integer|min:1|max:3650',
            'student_limit' => 'nullable|integer|min:1',
            'teacher_limit' => 'nullable|integer|min:1',
            'features' => 'nullable|array',
            'features.*' => 'string|max:255',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer',
        ]);
        $data['currency'] = 'NPR';

        return $data;
    }

    public function invoices(Request $r): Response
    {
        abort_unless($r->user()->can('invoices.manage'), 403);

        return Inertia::render('Admin/Institutions/Invoices', [
            'invoices' => InstitutionInvoice::with(['organization:id,name,slug', 'plan:id,name_en'])
                ->when($r->filled('status'), fn ($q) => $q->where('status', $r->string('status')))
                ->latest()->paginate(20)->withQueryString()
                ->through(fn ($i) => [...$i->toArray(), 'display_status' => $i->displayStatus()]),
            'organizations' => Organization::orderBy('name')->get(['id', 'name', 'slug']),
            'plans' => SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get(),
            'filters' => $r->only(['status']),
        ]);
    }

    public function storeInvoice(Request $r): RedirectResponse
    {
        abort_unless($r->user()->can('invoices.manage'), 403);
        $data = $r->validate([
            'organization_id' => 'required|integer|exists:organizations,id',
            'subscription_plan_id' => 'nullable|integer|exists:subscription_plans,id',
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'due_at' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
        ]);
        $taxPercent = (float) ($data['tax_percent'] ?? 0);
        $taxAmount = round($data['amount'] * $taxPercent / 100, 2);
        $invoice = InstitutionInvoice::create([
            'organization_id' => $data['organization_id'],
            'subscription_plan_id' => $data['subscription_plan_id'] ?? null,
            'invoice_number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'items' => [['description' => $data['description'], 'amount' => (float) $data['amount']]],
            'subtotal' => $data['amount'], 'tax_percent' => $taxPercent, 'tax_amount' => $taxAmount,
            'total' => round($data['amount'] + $taxAmount, 2), 'currency' => 'NPR',
            'status' => 'issued', 'issued_at' => now(),
            'due_at' => $data['due_at'] ?? now()->addDays(14),
            'notes' => $data['notes'] ?? null, 'created_by' => $r->user()->id,
        ]);
        $invoice->organization->owner?->notify(new MarketplaceNotification(
            'New institution invoice',
            "Invoice {$invoice->invoice_number} for NPR {$invoice->total} was issued.",
            route('institution.org.invoices', $invoice->organization->slug)
        ));

        return back()->with('success', "Invoice {$invoice->invoice_number} issued.");
    }

    /** Mark paid; if the invoice carries a plan, activate that subscription. */
    public function markInvoicePaid(Request $r, InstitutionInvoice $invoice): RedirectResponse
    {
        abort_unless($r->user()->can('invoices.manage'), 403);
        abort_if(in_array($invoice->status, ['paid', 'cancelled'], true), 422, 'Invoice is already closed.');
        $data = $r->validate([
            'payment_method' => 'nullable|string|max:50',
            'payment_reference' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($r, $invoice, $data) {
            $invoice->update([
                'status' => 'paid', 'paid_at' => now(),
                'payment_method' => $data['payment_method'] ?? 'manual',
                'payment_reference' => $data['payment_reference'] ?? null,
            ]);
            if ($invoice->subscription_plan_id) {
                $plan = SubscriptionPlan::findOrFail($invoice->subscription_plan_id);
                OrganizationSubscription::where('organization_id', $invoice->organization_id)
                    ->whereIn('status', ['trial', 'active'])
                    ->update(['status' => 'cancelled']);
                $subscription = OrganizationSubscription::create([
                    'organization_id' => $invoice->organization_id,
                    'subscription_plan_id' => $plan->id,
                    'status' => 'active',
                    'starts_at' => now(),
                    'ends_at' => now()->addDays($plan->duration_days),
                ]);
                $invoice->update(['organization_subscription_id' => $subscription->id]);
            }
        });
        $invoice->organization->owner?->notify(new MarketplaceNotification(
            'Invoice paid',
            "Invoice {$invoice->invoice_number} was marked paid. Your subscription is active.",
            route('institution.org.subscription', $invoice->organization->slug)
        ));
        $this->audit->log('institution.invoice-paid', $r->user(), $invoice->organization, null,
            ['invoice_id' => $invoice->id]);

        return back()->with('success', 'Invoice marked paid and subscription activated.');
    }

    public function cancelInvoice(Request $r, InstitutionInvoice $invoice): RedirectResponse
    {
        abort_unless($r->user()->can('invoices.manage'), 403);
        abort_if($invoice->status === 'paid', 422, 'Paid invoices cannot be cancelled.');
        $invoice->update(['status' => 'cancelled']);

        return back()->with('success', 'Invoice cancelled.');
    }
}
