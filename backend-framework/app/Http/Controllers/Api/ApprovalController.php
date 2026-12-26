<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApprovalController extends Controller
{
    private function scopedRequest(
        Request $request,
        int $purchaseRequest
    ): PurchaseRequest {
        $organizationId = (int) $request->attributes->get('organization_id');

        $branchIds = DB::table('branch_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $request->user()->id)
            ->pluck('branch_id');

        return PurchaseRequest::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->findOrFail($purchaseRequest);
    }

    public function approve(
        Request $request,
        int $purchaseRequest,
        int $approval,
        ApprovalService $service
    ) {
        $data = $request->validate([
            'comments' => ['nullable', 'string', 'max:5000'],
        ]);

        $record = $this->scopedRequest($request, $purchaseRequest);

        $updated = $service->decide(
            $request,
            $record,
            $approval,
            'approve',
            $data['comments'] ?? null
        );

        return response()->json([
            'message' => 'Approval step completed.',
            'purchase_request' => $updated,
        ]);
    }

    public function reject(
        Request $request,
        int $purchaseRequest,
        int $approval,
        ApprovalService $service
    ) {
        $data = $request->validate([
            'comments' => ['required', 'string', 'min:3', 'max:5000'],
        ]);

        $record = $this->scopedRequest($request, $purchaseRequest);

        $updated = $service->decide(
            $request,
            $record,
            $approval,
            'reject',
            $data['comments']
        );

        return response()->json([
            'message' => 'Purchase request rejected.',
            'purchase_request' => $updated,
        ]);
    }
}
