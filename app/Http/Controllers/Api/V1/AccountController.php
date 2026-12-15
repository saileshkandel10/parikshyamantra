<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\AccountDeletionRequest;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mobile Phase 9: read-only own orders + audited account-deletion
 * request (records the request; never deletes the account itself).
 */
class AccountController extends Controller
{
    public function orders(Request $request): JsonResponse
    {
        $page = Order::where('user_id', $request->user()->id)
            ->with(['items'])
            ->latest('id')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        // Invoices link by orders.invoice_id (commerce) or invoices.order_id.
        $invoices = Invoice::where('user_id', $request->user()->id)
            ->where(fn ($q) => $q
                ->whereIn('order_id', $page->getCollection()->pluck('id'))
                ->orWhereIn('id', $page->getCollection()->pluck('invoice_id')->filter()))
            ->get();
        $byOrder = $invoices->whereNotNull('order_id')->keyBy('order_id');
        $byId = $invoices->keyBy('id');

        return ApiPresenter::paginated($page, function (Order $o) use ($byOrder, $byId) {
            $invoice = ($o->invoice_id ? $byId->get($o->invoice_id) : null) ?? $byOrder->get($o->id);
            $items = $o->items->map(fn ($i) => [
                'id' => $i->id,
                'item_type' => $i->item_type,
                'item_id' => (int) $i->item_id,
                'title' => $i->title_snapshot,
                'price' => (float) $i->price,
                'discount' => (float) $i->discount,
                'tax' => (float) $i->tax,
                'total' => (float) $i->total,
                'fulfillment_status' => $i->fulfillment_status,
            ])->values()->all();
            if ($items === [] && $o->item_type) {
                // Legacy single-item orders predate order_items.
                $items = [[
                    'id' => null,
                    'item_type' => $o->item_type,
                    'item_id' => (int) $o->item_id,
                    'title' => $o->itemTitle(),
                    'price' => (float) ($o->amount ?? 0),
                    'discount' => 0.0,
                    'tax' => 0.0,
                    'total' => (float) ($o->total ?: $o->amount ?: 0),
                    'fulfillment_status' => null,
                ]];
            }

            return [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'total' => (float) ($o->total ?: $o->amount ?: 0),
                'subtotal' => $o->subtotal !== null ? (float) $o->subtotal : null,
                'discount' => $o->discount !== null ? (float) $o->discount : null,
                'tax' => $o->tax !== null ? (float) $o->tax : null,
                'currency' => $o->currency ?? 'NPR',
                'status' => $o->status,
                'payment_method' => $o->payment_method,
                'paid_at' => $o->paid_at?->toIso8601String(),
                'items' => $items,
                'invoice_id' => $invoice?->id,
                'invoice_number' => $invoice?->invoice_number,
                // Web invoice page (requires a web session); null when
                // no invoice has been issued for this order.
                'invoice_url' => $invoice ? url('/student/invoices/'.$invoice->id) : null,
                'created_at' => $o->created_at?->toIso8601String(),
            ];
        });
    }

    /**
     * Record an account-deletion request for staff review. The account
     * is NOT deleted or disabled by this call. A second call while one
     * is pending returns the existing request (200, already_requested).
     */
    public function deleteAccountRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $user = $request->user();

        $existing = AccountDeletionRequest::where('user_id', $user->id)
            ->where('status', 'pending')->latest('id')->first();
        if ($existing) {
            return ApiPresenter::ok($this->deletionRow($existing, already: true));
        }

        $record = AccountDeletionRequest::create([
            'user_id' => $user->id,
            'reason' => $data['reason'] ?? null,
            'status' => 'pending',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 512),
        ]);

        AuditLog::create([
            'actor_id' => $user->id,
            'action' => 'account.deletion_requested',
            'auditable_type' => AccountDeletionRequest::class,
            'auditable_id' => $record->id,
            'new_values' => ['status' => 'pending', 'reason' => $record->reason],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 512),
        ]);

        return ApiPresenter::ok($this->deletionRow($record, already: false), 201);
    }

    private function deletionRow(AccountDeletionRequest $r, bool $already): array
    {
        return [
            'id' => $r->id,
            'status' => $r->status,
            'reason' => $r->reason,
            'already_requested' => $already,
            'account_deleted' => false,
            'message' => 'Your account deletion request has been recorded. '
                .'Our team will review it; your account remains active until then.',
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}
