<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Quotation;
use App\Models\RequestForQuotation;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuotationController extends Controller
{
    private function organizationId(Request $request): int
    {
        return (int) $request->attributes->get('organization_id');
    }

    private function accessibleBranchIds(Request $request)
    {
        return DB::table('branch_user')
            ->where('organization_id', $this->organizationId($request))
            ->where('user_id', $request->user()->id)
            ->pluck('branch_id');
    }

    private function rfqQuery(Request $request)
    {
        return RequestForQuotation::query()
            ->where('organization_id', $this->organizationId($request))
            ->whereIn('branch_id', $this->accessibleBranchIds($request));
    }

    private function quotationQuery(Request $request)
    {
        return Quotation::query()
            ->where('organization_id', $this->organizationId($request));
    }

    private function audit(
        Request $request,
        string $event,
        Quotation $quotation,
        ?array $old = null,
        ?array $new = null
    ): void {
        AuditLog::create([
            'organization_id' => $this->organizationId($request),
            'user_id' => $request->user()->id,
            'event' => 'quotation.' . $event,
            'auditable_type' => Quotation::class,
            'auditable_id' => $quotation->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            'created_at' => now(),
        ]);
    }

    private function snapshot(Quotation $quotation): array
    {
        return $quotation->only([
            'reference', 'request_for_quotation_id', 'supplier_id',
            'status', 'total_amount', 'currency', 'payment_terms',
            'delivery_days', 'valid_until',
        ]);
    }

    private function validateItems(Request $request, RequestForQuotation $rfq): array
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.rfq_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0'],
            'items.*.notes' => ['nullable', 'string'],
            'payment_terms' => ['nullable', 'string', 'max:180'],
            'delivery_days' => ['nullable', 'integer', 'min:0'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $rfqItems = $rfq->items()->get()->keyBy('id');
        $submittedIds = collect($data['items'])
            ->pluck('rfq_item_id')
            ->map(fn ($id) => (int) $id);

        abort_unless(
            $submittedIds->count() === $rfqItems->count()
                && $submittedIds->diff($rfqItems->keys())->isEmpty(),
            422,
            'A quotation must contain exactly all RFQ items.'
        );

        foreach ($data['items'] as $item) {
            $rfqItem = $rfqItems->get((int) $item['rfq_item_id']);

            abort_unless(
                (float) $item['quantity'] === (float) $rfqItem->quantity,
                422,
                'Quotation item quantities must match the RFQ quantities.'
            );
        }

        return $data;
    }

    private function saveItems(Quotation $quotation, array $items): float
    {
        $total = 0;

        foreach ($items as $item) {
            $lineTotal = round(
                (float) $item['quantity'] * (float) $item['unit_price'],
                4
            );

            $quotation->items()->create([
                'rfq_item_id' => $item['rfq_item_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'total_price' => $lineTotal,
                'notes' => $item['notes'] ?? null,
            ]);

            $total += $lineTotal;
        }

        return round($total, 4);
    }

    public function index(Request $request, int $rfq)
    {
        $record = $this->rfqQuery($request)->findOrFail($rfq);

        return response()->json([
            'data' => $record->quotations()
                ->with(['supplier', 'items.rfqItem'])
                ->latest()
                ->paginate(20),
        ]);
    }

    public function store(Request $request, int $rfq)
    {
        $record = $this->rfqQuery($request)
            ->with('purchaseRequest')
            ->findOrFail($rfq);

        abort_unless($record->status === 'Issued', 422,
            'Quotations can only be submitted to issued RFQs.');

        abort_if(
            $record->closing_at && now()->greaterThan($record->closing_at),
            422,
            'The RFQ submission deadline has passed.'
        );

        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
        ]);

        $supplier = Supplier::query()
            ->where('organization_id', $this->organizationId($request))
            ->where('status', 'active')
            ->whereKey($data['supplier_id'])
            ->firstOrFail();

        abort_unless(
            $record->suppliers()->whereKey($supplier->id)->exists(),
            403,
            'This supplier was not invited to the RFQ.'
        );

        abort_if(
            $record->quotations()->where('supplier_id', $supplier->id)->exists(),
            422,
            'This supplier has already submitted a quotation.'
        );

        $items = $this->validateItems($request, $record);

        $quotation = DB::transaction(function () use (
            $request, $record, $supplier, $items
        ) {
            $quotation = Quotation::create([
                'organization_id' => $this->organizationId($request),
                'request_for_quotation_id' => $record->id,
                'supplier_id' => $supplier->id,
                'reference' => 'QUO-' . now()->format('Y') . '-'
                    . strtoupper(Str::random(8)),
                'status' => 'Submitted',
                'total_amount' => 0,
                'currency' => $record->purchaseRequest->currency ?? 'MAD',
                'payment_terms' => $items['payment_terms'] ?? null,
                'delivery_days' => $items['delivery_days'] ?? null,
                'valid_until' => $items['valid_until'] ?? null,
                'submitted_at' => now(),
                'notes' => $items['notes'] ?? null,
            ]);

            $total = $this->saveItems($quotation, $items['items']);
            $quotation->update(['total_amount' => $total]);

            $record->suppliers()->updateExistingPivot($supplier->id, [
                'status' => 'Responded',
                'responded_at' => now(),
            ]);

            $this->audit(
                $request,
                'submitted',
                $quotation,
                null,
                $this->snapshot($quotation)
            );

            return $quotation;
        });

        return response()->json([
            'message' => 'Quotation submitted successfully.',
            'data' => $quotation->load(['supplier', 'items']),
        ], 201);
    }

    public function show(Request $request, int $rfq, int $quotation)
    {
        $this->rfqQuery($request)->findOrFail($rfq);

        $record = $this->quotationQuery($request)
            ->where('request_for_quotation_id', $rfq)
            ->with(['supplier', 'items.rfqItem'])
            ->findOrFail($quotation);

        return response()->json(['data' => $record]);
    }

    public function update(Request $request, int $rfq, int $quotation)
    {
        $rfqRecord = $this->rfqQuery($request)->findOrFail($rfq);

        abort_unless($rfqRecord->status === 'Issued', 422,
            'This RFQ is no longer accepting quotation updates.');

        abort_if(
            $rfqRecord->closing_at && now()->greaterThan($rfqRecord->closing_at),
            422,
            'The RFQ submission deadline has passed.'
        );

        $record = $this->quotationQuery($request)
            ->where('request_for_quotation_id', $rfq)
            ->findOrFail($quotation);

        abort_unless($record->status === 'Submitted', 422,
            'Only submitted quotations can be updated.');

        $data = $this->validateItems($request, $rfqRecord);

        DB::transaction(function () use ($request, $record, $data) {
            $old = $this->snapshot($record);

            $record->items()->delete();
            $total = $this->saveItems($record, $data['items']);

            $record->update([
                'total_amount' => $total,
                'payment_terms' => $data['payment_terms'] ?? null,
                'delivery_days' => $data['delivery_days'] ?? null,
                'valid_until' => $data['valid_until'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $record->refresh();

            $this->audit(
                $request,
                'updated',
                $record,
                $old,
                $this->snapshot($record)
            );
        });

        return response()->json([
            'message' => 'Quotation updated successfully.',
            'data' => $record->fresh(['supplier', 'items']),
        ]);
    }

    public function destroy(Request $request, int $rfq, int $quotation)
    {
        $rfqRecord = $this->rfqQuery($request)->findOrFail($rfq);

        abort_unless($rfqRecord->status === 'Issued', 422);

        $record = $this->quotationQuery($request)
            ->where('request_for_quotation_id', $rfq)
            ->findOrFail($quotation);

        abort_unless($record->status === 'Submitted', 422);

        DB::transaction(function () use ($request, $record) {
            $this->audit(
                $request,
                'deleted',
                $record,
                $this->snapshot($record),
                null
            );

            $record->delete();
        });

        return response()->noContent();
    }

    public function award(Request $request, int $rfq, int $quotation)
    {
        $rfqRecord = $this->rfqQuery($request)->findOrFail($rfq);

        abort_unless($rfqRecord->status === 'Issued', 422,
            'Only issued RFQs can be awarded.');

        $winner = $this->quotationQuery($request)
            ->where('request_for_quotation_id', $rfq)
            ->where('status', 'Submitted')
            ->findOrFail($quotation);

        DB::transaction(function () use ($request, $rfqRecord, $winner) {
            $oldRfq = $rfqRecord->only(['reference', 'status']);
            $oldWinner = $this->snapshot($winner);

            $rfqRecord->quotations()
                ->where('status', 'Submitted')
                ->whereKeyNot($winner->id)
                ->update(['status' => 'Rejected']);

            $winner->update(['status' => 'Awarded']);

            $rfqRecord->update([
                'status' => 'Awarded',
                'closed_at' => now(),
            ]);

            $this->audit(
                $request,
                'awarded',
                $winner,
                $oldWinner,
                $this->snapshot($winner)
            );

            AuditLog::create([
                'organization_id' => $this->organizationId($request),
                'user_id' => $request->user()->id,
                'event' => 'rfq.awarded',
                'auditable_type' => RequestForQuotation::class,
                'auditable_id' => $rfqRecord->id,
                'old_values' => $oldRfq,
                'new_values' => $rfqRecord->only(['reference', 'status', 'closed_at']),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
                'created_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Quotation awarded successfully.',
            'winning_quotation' => $winner->fresh(['supplier', 'items']),
            'rfq' => $rfqRecord->fresh(),
        ]);
    }
}