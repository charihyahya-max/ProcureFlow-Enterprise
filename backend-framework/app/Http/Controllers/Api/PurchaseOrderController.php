<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    private function organizationId(Request $request): int
    {
        return (int) $request->attributes->get('organization_id');
    }

    private function accessibleBranchIds(Request $request): array
    {
        return DB::table('branch_user')
            ->where('organization_id', $this->organizationId($request))
            ->where('user_id', $request->user()->id)
            ->pluck('branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function query(Request $request)
    {
        return PurchaseOrder::query()
            ->where('organization_id', $this->organizationId($request))
            ->whereIn('branch_id', $this->accessibleBranchIds($request));
    }

    private function snapshot(PurchaseOrder $order): array
    {
        return $order->only([
            'reference',
            'status',
            'quotation_id',
            'supplier_id',
            'subtotal',
            'tax_amount',
            'total_amount',
            'currency',
            'expected_delivery_date',
            'cancellation_reason',
        ]);
    }

    private function audit(
        Request $request,
        PurchaseOrder $order,
        string $event,
        ?array $old = null
    ): void {
        AuditLog::create([
            'organization_id' => $order->organization_id,
            'user_id' => $request->user()->id,
            'event' => 'purchase_order.' . $event,
            'auditable_type' => PurchaseOrder::class,
            'auditable_id' => $order->id,
            'old_values' => $old,
            'new_values' => $this->snapshot($order),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            'created_at' => now(),
        ]);
    }

    public function index(Request $request)
    {
        $orders = $this->query($request)
            ->with(['supplier', 'items', 'quotation', 'purchaseRequest'])
            ->when($request->filled('status'), fn ($q) =>
                $q->where('status', $request->string('status')->toString())
            )
            ->latest()
            ->paginate(20);

        return response()->json($orders);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'quotation_id' => ['required', 'integer', 'exists:quotations,id'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $organizationId = $this->organizationId($request);
        $branchIds = $this->accessibleBranchIds($request);

        $quotation = Quotation::query()
            ->with([
                'supplier',
                'items.rfqItem',
                'rfq.purchaseRequest',
            ])
            ->where('organization_id', $organizationId)
            ->where('status', 'Awarded')
            ->whereHas('rfq', function ($query) use ($organizationId, $branchIds) {
                $query->where('organization_id', $organizationId)
                    ->where('status', 'Awarded')
                    ->whereIn('branch_id', $branchIds);
            })
            ->findOrFail($validated['quotation_id']);

        if (PurchaseOrder::where('quotation_id', $quotation->id)->exists()) {
            return response()->json([
                'message' => 'A purchase order already exists for this awarded quotation.',
            ], 409);
        }

        if ($quotation->items->isEmpty()) {
            throw ValidationException::withMessages([
                'quotation_id' => ['The awarded quotation has no items.'],
            ]);
        }

        $order = DB::transaction(function () use (
            $request,
            $quotation,
            $validated,
            $organizationId
        ) {
            $rfq = $quotation->rfq;
            $purchaseRequest = $rfq->purchaseRequest;

            $subtotal = round(
                (float) $quotation->items->sum(
                    fn ($item) => (float) $item->total_price
                ),
                4
            );

            $order = PurchaseOrder::create([
                'organization_id' => $organizationId,
                'branch_id' => $rfq->branch_id,
                'purchase_request_id' => $purchaseRequest->id,
                'request_for_quotation_id' => $rfq->id,
                'quotation_id' => $quotation->id,
                'supplier_id' => $quotation->supplier_id,
                'created_by' => $request->user()->id,
                'reference' => 'PO-' . now()->format('Y') . '-' . strtoupper(bin2hex(random_bytes(4))),
                'status' => 'Draft',
                'currency' => $quotation->currency,
                'subtotal' => $subtotal,
                'tax_amount' => 0,
                'total_amount' => $subtotal,
                'payment_terms' => $quotation->payment_terms,
                'delivery_days' => $quotation->delivery_days,
                'expected_delivery_date' => $validated['expected_delivery_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($quotation->items as $quotationItem) {
                $rfqItem = $quotationItem->rfqItem;

                $order->items()->create([
                    'quotation_item_id' => $quotationItem->id,
                    'description' => $rfqItem->description,
                    'specifications' => $rfqItem->specifications,
                    'unit' => $rfqItem->unit,
                    'quantity' => $quotationItem->quantity,
                    'unit_price' => $quotationItem->unit_price,
                    'total_price' => $quotationItem->total_price,
                    'notes' => $quotationItem->notes,
                ]);
            }

            $this->audit($request, $order, 'created');

            return $order;
        });

        return response()->json([
            'data' => $order->load([
                'supplier',
                'items',
                'quotation',
                'purchaseRequest',
            ]),
        ], 201);
    }

    public function show(Request $request, int $purchase_order)
    {
        $order = $this->query($request)
            ->with(['supplier', 'items', 'quotation', 'rfq', 'purchaseRequest'])
            ->findOrFail($purchase_order);

        return response()->json(['data' => $order]);
    }

    public function update(Request $request, int $purchase_order)
    {
        $order = $this->query($request)->findOrFail($purchase_order);

        abort_unless($order->status === 'Draft', 422, 'Only draft purchase orders can be edited.');

        $validated = $request->validate([
            'expected_delivery_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:today'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $old = $this->snapshot($order);
        $order->update($validated);
        $this->audit($request, $order, 'updated', $old);

        return response()->json(['data' => $order->fresh()->load('items')]);
    }

    public function destroy(Request $request, int $purchase_order)
    {
        $order = $this->query($request)->findOrFail($purchase_order);

        abort_unless($order->status === 'Draft', 422, 'Only draft purchase orders can be deleted.');

        $old = $this->snapshot($order);
        $order->delete();
        $this->audit($request, $order, 'deleted', $old);

        return response()->json(['message' => 'Purchase order deleted successfully.']);
    }

    public function issue(Request $request, int $purchase_order)
    {
        $order = $this->query($request)->findOrFail($purchase_order);

        abort_unless($order->status === 'Draft', 422, 'Only draft purchase orders can be issued.');

        $old = $this->snapshot($order);
        $order->update([
            'status' => 'Issued',
            'issued_at' => now(),
        ]);

        $this->audit($request, $order, 'issued', $old);

        return response()->json(['data' => $order->fresh()->load('items')]);
    }

    public function acknowledge(Request $request, int $purchase_order)
    {
        $order = $this->query($request)->findOrFail($purchase_order);

        abort_unless($order->status === 'Issued', 422, 'Only issued purchase orders can be acknowledged.');

        $old = $this->snapshot($order);
        $order->update([
            'status' => 'Acknowledged',
            'acknowledged_at' => now(),
        ]);

        $this->audit($request, $order, 'acknowledged', $old);

        return response()->json(['data' => $order]);
    }

    public function start(Request $request, int $purchase_order)
    {
        $order = $this->query($request)->findOrFail($purchase_order);

        abort_unless($order->status === 'Acknowledged', 422, 'Only acknowledged purchase orders can be started.');

        $old = $this->snapshot($order);
        $order->update([
            'status' => 'In Progress',
            'started_at' => now(),
        ]);

        $this->audit($request, $order, 'started', $old);

        return response()->json(['data' => $order]);
    }

    public function complete(Request $request, int $purchase_order)
    {
        $order = $this->query($request)->findOrFail($purchase_order);

        abort_unless($order->status === 'In Progress', 422, 'Only purchase orders in progress can be completed.');

        $old = $this->snapshot($order);
        $order->update([
            'status' => 'Completed',
            'completed_at' => now(),
        ]);

        $this->audit($request, $order, 'completed', $old);

        return response()->json(['data' => $order]);
    }

    public function cancel(Request $request, int $purchase_order)
    {
        $order = $this->query($request)->findOrFail($purchase_order);

        abort_unless(
            in_array($order->status, ['Draft', 'Issued', 'Acknowledged', 'In Progress'], true),
            422,
            'This purchase order cannot be cancelled.'
        );

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $old = $this->snapshot($order);
        $order->update([
            'status' => 'Cancelled',
            'cancelled_at' => now(),
            'cancellation_reason' => $validated['reason'],
        ]);

        $this->audit($request, $order, 'cancelled', $old);

        return response()->json(['data' => $order]);
    }
}