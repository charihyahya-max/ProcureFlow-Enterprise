<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PurchaseRequest;
use App\Models\RequestForQuotation;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RequestForQuotationController extends Controller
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

    private function query(Request $request)
    {
        return RequestForQuotation::query()
            ->where('organization_id', $this->organizationId($request))
            ->whereIn('branch_id', $this->accessibleBranchIds($request));
    }

    private function audit(
        Request $request,
        string $event,
        RequestForQuotation $rfq,
        ?array $old = null,
        ?array $new = null
    ): void {
        AuditLog::create([
            'organization_id' => $this->organizationId($request),
            'user_id' => $request->user()->id,
            'event' => 'rfq.' . $event,
            'auditable_type' => RequestForQuotation::class,
            'auditable_id' => $rfq->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            'created_at' => now(),
        ]);
    }

    private function snapshot(RequestForQuotation $rfq): array
    {
        return $rfq->only([
            'reference', 'title', 'description', 'status',
            'purchase_request_id', 'branch_id', 'issued_at',
            'closing_at', 'closed_at',
        ]);
    }

    public function index(Request $request)
    {
        $query = $this->query($request)->with([
            'items',
            'suppliers',
            'purchaseRequest',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->latest()->paginate(20));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'purchase_request_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string'],
            'closing_at' => ['nullable', 'date', 'after:now'],
            'supplier_ids' => ['required', 'array', 'min:1'],
            'supplier_ids.*' => ['required', 'integer', 'distinct'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit' => ['nullable', 'string', 'max:40'],
            'items.*.specifications' => ['nullable', 'string'],
        ]);

        $orgId = $this->organizationId($request);

        $purchaseRequest = PurchaseRequest::query()
            ->where('organization_id', $orgId)
            ->whereIn('branch_id', $this->accessibleBranchIds($request))
            ->whereKey($data['purchase_request_id'])
            ->where('status', 'Approved')
            ->firstOrFail();

        $suppliers = Supplier::query()
            ->where('organization_id', $orgId)
            ->where('status', 'active')
            ->whereIn('id', $data['supplier_ids'])
            ->get();

        abort_unless(
            $suppliers->count() === count(array_unique($data['supplier_ids'])),
            422,
            'All selected suppliers must be active members of this organization.'
        );

        $rfq = DB::transaction(function () use (
            $request, $data, $orgId, $purchaseRequest, $suppliers
        ) {
            $rfq = RequestForQuotation::create([
                'organization_id' => $orgId,
                'purchase_request_id' => $purchaseRequest->id,
                'branch_id' => $purchaseRequest->branch_id,
                'created_by' => $request->user()->id,
                'reference' => 'RFQ-' . now()->format('Y') . '-'
                    . strtoupper(Str::random(8)),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status' => 'Draft',
                'closing_at' => $data['closing_at'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $rfq->items()->create([
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'unit',
                    'specifications' => $item['specifications'] ?? null,
                ]);
            }

            $rfq->suppliers()->attach(
                $suppliers->pluck('id')->all(),
                [
                    'status' => 'Invited',
                    'invited_at' => now(),
                ]
            );

            $this->audit(
                $request,
                'created',
                $rfq,
                null,
                $this->snapshot($rfq)
            );

            return $rfq;
        });

        return response()->json([
            'message' => 'RFQ created successfully.',
            'data' => $rfq->load(['items', 'suppliers']),
        ], 201);
    }

    public function show(Request $request, int $rfq)
    {
        $record = $this->query($request)
            ->with([
                'items',
                'suppliers',
                'purchaseRequest',
                'quotations.supplier',
                'quotations.items',
            ])
            ->findOrFail($rfq);

        return response()->json(['data' => $record]);
    }

    public function update(Request $request, int $rfq)
    {
        $record = $this->query($request)->findOrFail($rfq);

        abort_unless($record->status === 'Draft', 422,
            'Only draft RFQs can be updated.');

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string'],
            'closing_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);

        DB::transaction(function () use ($request, $record, $data) {
            $old = $this->snapshot($record);
            $record->update($data);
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
            'message' => 'RFQ updated successfully.',
            'data' => $record->fresh(['items', 'suppliers']),
        ]);
    }

    public function destroy(Request $request, int $rfq)
    {
        $record = $this->query($request)->findOrFail($rfq);

        abort_unless($record->status === 'Draft', 422,
            'Only draft RFQs can be deleted.');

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

    public function issue(Request $request, int $rfq)
    {
        $record = $this->query($request)
            ->with(['items', 'suppliers'])
            ->findOrFail($rfq);

        abort_unless($record->status === 'Draft', 422,
            'Only draft RFQs can be issued.');

        abort_if($record->items->isEmpty(), 422,
            'An RFQ must contain at least one item.');

        abort_if($record->suppliers->isEmpty(), 422,
            'An RFQ must invite at least one supplier.');

        DB::transaction(function () use ($request, $record) {
            $old = $this->snapshot($record);

            $record->update([
                'status' => 'Issued',
                'issued_at' => now(),
            ]);

            $this->audit(
                $request,
                'issued',
                $record,
                $old,
                $this->snapshot($record)
            );
        });

        return response()->json([
            'message' => 'RFQ issued successfully.',
            'data' => $record->fresh(['items', 'suppliers']),
        ]);
    }

    public function compare(Request $request, int $rfq)
    {
        $record = $this->query($request)
            ->with([
                'items',
                'quotations.supplier',
                'quotations.items.rfqItem',
            ])
            ->findOrFail($rfq);

        return response()->json([
            'rfq' => $record->only(['id', 'reference', 'title', 'status']),
            'comparison' => $record->quotations
                ->whereIn('status', ['Submitted', 'Awarded'])
                ->sortBy('total_amount')
                ->values(),
        ]);
    }
}