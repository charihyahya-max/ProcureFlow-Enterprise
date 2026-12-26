<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\PurchaseRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseRequestController extends Controller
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

    private function scopedRequests(Request $request)
    {
        return PurchaseRequest::query()
            ->where('organization_id', $this->organizationId($request))
            ->whereIn('branch_id', $this->accessibleBranchIds($request));
    }

    private function authorizeOwner(
        PurchaseRequest $record,
        Request $request
    ): void {
        abort_unless(
            (int) $record->requester_id === (int) $request->user()->id,
            403,
            'You can only manage your own purchase requests.'
        );
    }

    private function auditSnapshot(PurchaseRequest $record): array
    {
        return $record->only([
            'reference',
            'title',
            'description',
            'amount',
            'currency',
            'status',
            'priority',
            'needed_by',
            'submitted_at',
        ]);
    }

    private function audit(
        Request $request,
        string $event,
        PurchaseRequest $record,
        array $oldValues = [],
        array $newValues = []
    ): void {
        AuditLog::create([
            'organization_id' => $this->organizationId($request),
            'user_id' => $request->user()->id,
            'event' => 'purchase_request.' . $event,
            'auditable_type' => PurchaseRequest::class,
            'auditable_id' => $record->id,
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => substr(
                (string) $request->userAgent(),
                0,
                2000
            ),
            'created_at' => now(),
        ]);
    }

    public function index(Request $request)
    {
        $query = $this->scopedRequests($request);

        if ($request->filled('status')) {
            $query->where(
                'status',
                $request->string('status')->toString()
            );
        }

        return response()->json(
            $query->latest()->paginate(20)
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'branch_id' => [
                'required',
                'integer',
                'exists:branches,id',
            ],
            'department_id' => [
                'required',
                'integer',
                'exists:departments,id',
            ],
            'title' => [
                'required',
                'string',
                'max:180',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'amount' => [
                'required',
                'numeric',
                'gt:0',
            ],
            'priority' => [
                'sometimes',
                'in:Low,Normal,High',
            ],
            'needed_by' => [
                'nullable',
                'date',
            ],
        ]);

        $organizationId = $this->organizationId($request);

        $branch = Branch::query()
            ->where('organization_id', $organizationId)
            ->whereKey($data['branch_id'])
            ->whereIn(
                'id',
                $this->accessibleBranchIds($request)
            )
            ->where('status', 'active')
            ->firstOrFail();

        $departmentExists = Department::query()
            ->where('branch_id', $branch->id)
            ->whereKey($data['department_id'])
            ->where('status', 'active')
            ->exists();

        abort_unless(
            $departmentExists,
            422,
            'Invalid department for this branch.'
        );

        $record = DB::transaction(function () use (
            $request,
            $data,
            $organizationId,
            $branch
        ) {
            $record = PurchaseRequest::create([
                'organization_id' => $organizationId,
                'branch_id' => $branch->id,
                'department_id' => $data['department_id'],
                'requester_id' => $request->user()->id,
                'reference' => 'PR-' . now()->format('Y') . '-'
                    . strtoupper(Str::random(8)),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'amount' => $data['amount'],
                'currency' => 'MAD',
                'status' => 'Draft',
                'priority' => $data['priority'] ?? 'Normal',
                'needed_by' => $data['needed_by'] ?? null,
            ]);

            $this->audit(
                $request,
                'created',
                $record,
                [],
                $this->auditSnapshot($record)
            );

            return $record;
        });

        return response()->json($record, 201);
    }

    public function show(Request $request, int $purchaseRequest)
    {
        $record = $this->scopedRequests($request)
            ->findOrFail($purchaseRequest);

        return response()->json($record);
    }

    public function update(Request $request, int $purchaseRequest)
    {
        $record = $this->scopedRequests($request)
            ->findOrFail($purchaseRequest);

        $this->authorizeOwner($record, $request);

        abort_unless($record->status === 'Draft', 422);

        $data = $request->validate([
            'title' => [
                'sometimes',
                'required',
                'string',
                'max:180',
            ],
            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'amount' => [
                'sometimes',
                'required',
                'numeric',
                'gt:0',
            ],
            'priority' => [
                'sometimes',
                'required',
                'in:Low,Normal,High',
            ],
            'needed_by' => [
                'sometimes',
                'nullable',
                'date',
            ],
        ]);

        $record = DB::transaction(function () use (
            $request,
            $record,
            $data
        ) {
            $oldValues = $this->auditSnapshot($record);

            $record->update($data);
            $record->refresh();

            $this->audit(
                $request,
                'updated',
                $record,
                $oldValues,
                $this->auditSnapshot($record)
            );

            return $record;
        });

        return response()->json($record);
    }

    public function destroy(Request $request, int $purchaseRequest)
    {
        $record = $this->scopedRequests($request)
            ->findOrFail($purchaseRequest);

        $this->authorizeOwner($record, $request);

        abort_unless($record->status === 'Draft', 422);

        DB::transaction(function () use ($request, $record) {
            $oldValues = $this->auditSnapshot($record);

            $record->delete();

            $this->audit(
                $request,
                'deleted',
                $record,
                $oldValues,
                []
            );
        });

        return response()->noContent();
    }

    public function submit(
        Request $request,
        int $purchaseRequest,
        \App\Services\ApprovalService $approvalService
    ) {
        $record = $this->scopedRequests($request)
            ->findOrFail($purchaseRequest);

        $this->authorizeOwner($record, $request);

        $updated = $approvalService->submit($request, $record);

        return response()->json([
            'message' => 'Purchase request submitted for approval.',
            'purchase_request' => $updated,
            'approvals' => $updated->approvals,
        ]);
    }
}

