<?php

namespace App\Services;

use App\Models\ApprovalWorkflow;
use App\Models\AuditLog;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalService
{
    public function submit(
        Request $request,
        PurchaseRequest $purchaseRequest
    ): PurchaseRequest {
        return DB::transaction(function () use ($request, $purchaseRequest) {
            $record = PurchaseRequest::query()
                ->where('organization_id', $purchaseRequest->organization_id)
                ->lockForUpdate()
                ->findOrFail($purchaseRequest->id);

            if ($record->status !== 'Draft') {
                throw ValidationException::withMessages([
                    'status' => 'Only draft requests can be submitted.',
                ]);
            }

            $workflow = ApprovalWorkflow::query()
                ->where('organization_id', $record->organization_id)
                ->where('is_active', true)
                ->where(function ($query) use ($record) {
                    $query->whereNull('branch_id')
                        ->orWhere('branch_id', $record->branch_id);
                })
                ->where(function ($query) use ($record) {
                    $query->whereNull('department_id')
                        ->orWhere('department_id', $record->department_id);
                })
                ->where(function ($query) use ($record) {
                    $query->whereNull('min_amount')
                        ->orWhere('min_amount', '<=', $record->amount);
                })
                ->where(function ($query) use ($record) {
                    $query->whereNull('max_amount')
                        ->orWhere('max_amount', '>=', $record->amount);
                })
                ->orderByRaw('(branch_id IS NOT NULL) DESC')
                ->orderByRaw('(department_id IS NOT NULL) DESC')
                ->orderByRaw('(min_amount IS NOT NULL) DESC')
                ->first();

            if (!$workflow) {
                throw ValidationException::withMessages([
                    'workflow' => 'No active approval workflow matches this request.',
                ]);
            }

            $steps = $workflow->steps()->get();

            if ($steps->isEmpty() || !$steps->contains(
                fn ($step) => $step->is_required
            )) {
                throw ValidationException::withMessages([
                    'workflow' => 'The selected workflow must contain at least one required step.',
                ]);
            }

            $oldValues = ['status' => $record->status];

            foreach ($steps as $step) {
                PurchaseRequestApproval::create([
                    'organization_id' => $record->organization_id,
                    'purchase_request_id' => $record->id,
                    'workflow_id' => $workflow->id,
                    'approval_step_id' => $step->id,
                    'step_order' => $step->step_order,
                    'step_name' => $step->name,
                    'approver_role' => $step->approver_role,
                    'assigned_user_id' => $step->approver_user_id,
                    'status' => $step->is_required ? 'Pending' : 'Skipped',
                    'decided_at' => $step->is_required ? null : now(),
                    'comments' => $step->is_required
                        ? null
                        : 'Automatically skipped: optional step.',
                ]);
            }

            $record->update([
                'status' => 'Pending approval',
                'submitted_at' => now(),
            ]);

            $this->writeAudit(
                $request,
                $record,
                'purchase_request.submitted',
                $oldValues,
                [
                    'status' => $record->status,
                    'workflow_id' => $workflow->id,
                ]
            );

            return $record->fresh();
        });
    }

    public function decide(
        Request $request,
        PurchaseRequest $purchaseRequest,
        int $approvalId,
        string $decision,
        ?string $comments = null
    ): PurchaseRequest {
        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Decision must be approve or reject.',
            ]);
        }

        if ($decision === 'reject' && blank($comments)) {
            throw ValidationException::withMessages([
                'comments' => 'A rejection reason is required.',
            ]);
        }

        return DB::transaction(function () use (
            $request,
            $purchaseRequest,
            $approvalId,
            $decision,
            $comments
        ) {
            $record = PurchaseRequest::query()
                ->where('organization_id', $purchaseRequest->organization_id)
                ->lockForUpdate()
                ->findOrFail($purchaseRequest->id);

            if ($record->status !== 'Pending approval') {
                throw ValidationException::withMessages([
                    'status' => 'This request is not awaiting approval.',
                ]);
            }

            $approval = PurchaseRequestApproval::query()
                ->where('organization_id', $record->organization_id)
                ->where('purchase_request_id', $record->id)
                ->lockForUpdate()
                ->findOrFail($approvalId);

            if ($approval->status !== 'Pending') {
                throw ValidationException::withMessages([
                    'approval' => 'This approval step is no longer pending.',
                ]);
            }

            $currentStep = PurchaseRequestApproval::query()
                ->where('purchase_request_id', $record->id)
                ->where('status', 'Pending')
                ->orderBy('step_order')
                ->lockForUpdate()
                ->first();

            if (!$currentStep || $currentStep->id !== $approval->id) {
                throw ValidationException::withMessages([
                    'approval' => 'Approval steps must be completed in sequence.',
                ]);
            }

            $user = $request->user();

            if ((int) $record->requester_id === (int) $user->id) {
                abort(403, 'A requester cannot approve their own purchase request.');
            }

            $membership = DB::table('organization_user')
                ->where('organization_id', $record->organization_id)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->first();

            abort_unless(
                $membership && $membership->role === $approval->approver_role,
                403,
                'You do not have the role required for this approval step.'
            );

            if (
                $approval->assigned_user_id !== null
                && (int) $approval->assigned_user_id !== (int) $user->id
            ) {
                abort(403, 'This approval is assigned to another user.');
            }

            $oldValues = [
                'request_status' => $record->status,
                'approval_status' => $approval->status,
            ];

            $approval->update([
                'status' => $decision === 'approve' ? 'Approved' : 'Rejected',
                'decided_by' => $user->id,
                'comments' => $comments,
                'decided_at' => now(),
            ]);

            if ($decision === 'reject') {
                PurchaseRequestApproval::query()
                    ->where('purchase_request_id', $record->id)
                    ->where('status', 'Pending')
                    ->update([
                        'status' => 'Cancelled',
                        'comments' => 'Cancelled because an earlier step was rejected.',
                        'updated_at' => now(),
                    ]);

                $record->update(['status' => 'Rejected']);
            } else {
                $hasNextStep = PurchaseRequestApproval::query()
                    ->where('purchase_request_id', $record->id)
                    ->where('status', 'Pending')
                    ->exists();

                if (!$hasNextStep) {
                    $record->update(['status' => 'Approved']);
                }
            }

            $this->writeAudit(
                $request,
                $record,
                'purchase_request.' . ($decision === 'approve' ? 'approval_approved' : 'approval_rejected'),
                $oldValues,
                [
                    'request_status' => $record->fresh()->status,
                    'approval_id' => $approval->id,
                    'approval_status' => $approval->status,
                    'decided_by' => $user->id,
                    'comments' => $comments,
                ]
            );

            return $record->fresh();
        });
    }

    private function writeAudit(
        Request $request,
        PurchaseRequest $record,
        string $event,
        array $oldValues,
        array $newValues
    ): void {
        AuditLog::create([
            'organization_id' => $record->organization_id,
            'user_id' => $request->user()->id,
            'event' => $event,
            'auditable_type' => PurchaseRequest::class,
            'auditable_id' => $record->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            'created_at' => now(),
        ]);
    }
}
