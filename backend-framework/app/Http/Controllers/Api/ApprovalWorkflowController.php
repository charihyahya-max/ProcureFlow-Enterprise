<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApprovalWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalWorkflowController extends Controller
{
    private function organizationId(Request $request): int
    {
        return (int) $request->attributes->get('organization_id');
    }

    private function authorizeManager(Request $request): void
    {
        $role = DB::table('organization_user')
            ->where('organization_id', $this->organizationId($request))
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->value('role');

        $allowed = array_map(
            fn ($value) => mb_strtolower($value),
            config('procureflow.workflow_manager_roles', [])
        );

        abort_unless(
            $role && in_array(mb_strtolower($role), $allowed, true),
            403,
            'You are not authorized to manage approval workflows.'
        );
    }

    private function validateWorkflow(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],

            'steps' => ['required', 'array', 'min:1'],
            'steps.*.step_order' => [
                'required', 'integer', 'min:1', 'distinct'
            ],
            'steps.*.name' => ['required', 'string', 'max:150'],
            'steps.*.approver_role' => [
                'required', 'string', 'max:50'
            ],
            'steps.*.approver_user_id' => [
                'nullable', 'integer', 'exists:users,id'
            ],
            'steps.*.is_required' => [
                'sometimes', 'boolean'
            ],
        ]);

        $organizationId = $this->organizationId($request);

        if (
            isset($data['min_amount'], $data['max_amount'])
            && $data['min_amount'] > $data['max_amount']
        ) {
            throw ValidationException::withMessages([
                'max_amount' => 'Maximum amount must be greater than or equal to minimum amount.',
            ]);
        }

        if (!empty($data['branch_id'])) {
            $branchExists = DB::table('branches')
                ->where('id', $data['branch_id'])
                ->where('organization_id', $organizationId)
                ->exists();

            if (!$branchExists) {
                throw ValidationException::withMessages([
                    'branch_id' => 'The selected branch does not belong to this organization.',
                ]);
            }
        }

        if (!empty($data['department_id'])) {
            $department = DB::table('departments')
                ->where('id', $data['department_id'])
                ->where('organization_id', $organizationId)
                ->first();

            if (!$department) {
                throw ValidationException::withMessages([
                    'department_id' => 'The selected department does not belong to this organization.',
                ]);
            }

            if (
                !empty($data['branch_id'])
                && (int) $department->branch_id !== (int) $data['branch_id']
            ) {
                throw ValidationException::withMessages([
                    'department_id' => 'The department does not belong to the selected branch.',
                ]);
            }
        }

        $hasRequiredStep = false;

        foreach ($data['steps'] as $step) {
            if ($step['is_required'] ?? true) {
                $hasRequiredStep = true;
            }

            if (!empty($step['approver_user_id'])) {
                $member = DB::table('organization_user')
                    ->where('organization_id', $organizationId)
                    ->where('user_id', $step['approver_user_id'])
                    ->where('status', 'active')
                    ->exists();

                if (!$member) {
                    throw ValidationException::withMessages([
                        'steps' => 'Every assigned approver must be an active member of this organization.',
                    ]);
                }
            }
        }

        if (!$hasRequiredStep) {
            throw ValidationException::withMessages([
                'steps' => 'At least one approval step must be required.',
            ]);
        }

        return $data;
    }

    public function index(Request $request)
    {
        $this->authorizeManager($request);

        $workflows = ApprovalWorkflow::query()
            ->where('organization_id', $this->organizationId($request))
            ->with('steps')
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json($workflows);
    }

    public function store(Request $request)
    {
        $this->authorizeManager($request);
        $data = $this->validateWorkflow($request);

        $workflow = DB::transaction(function () use ($data, $request) {
            $workflow = ApprovalWorkflow::create([
                'organization_id' => $this->organizationId($request),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'min_amount' => $data['min_amount'] ?? null,
                'max_amount' => $data['max_amount'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            foreach ($data['steps'] as $step) {
                $workflow->steps()->create([
                    'step_order' => $step['step_order'],
                    'name' => $step['name'],
                    'approver_role' => $step['approver_role'],
                    'approver_user_id' => $step['approver_user_id'] ?? null,
                    'is_required' => $step['is_required'] ?? true,
                ]);
            }

            return $workflow->load('steps');
        });

        return response()->json([
            'message' => 'Approval workflow created successfully.',
            'workflow' => $workflow,
        ], 201);
    }

    public function show(Request $request, int $approvalWorkflow)
    {
        $this->authorizeManager($request);

        $workflow = ApprovalWorkflow::query()
            ->where('organization_id', $this->organizationId($request))
            ->with('steps')
            ->findOrFail($approvalWorkflow);

        return response()->json(['workflow' => $workflow]);
    }

    public function update(Request $request, int $approvalWorkflow)
    {
        $this->authorizeManager($request);
        $data = $this->validateWorkflow($request);

        $workflow = DB::transaction(function () use (
            $request,
            $approvalWorkflow,
            $data
        ) {
            $workflow = ApprovalWorkflow::query()
                ->where('organization_id', $this->organizationId($request))
                ->lockForUpdate()
                ->findOrFail($approvalWorkflow);

            $workflow->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'min_amount' => $data['min_amount'] ?? null,
                'max_amount' => $data['max_amount'] ?? null,
                'is_active' => $data['is_active'] ?? $workflow->is_active,
            ]);

            // Existing approval records keep their snapshot values.
            $workflow->steps()->delete();

            foreach ($data['steps'] as $step) {
                $workflow->steps()->create([
                    'step_order' => $step['step_order'],
                    'name' => $step['name'],
                    'approver_role' => $step['approver_role'],
                    'approver_user_id' => $step['approver_user_id'] ?? null,
                    'is_required' => $step['is_required'] ?? true,
                ]);
            }

            return $workflow->load('steps');
        });

        return response()->json([
            'message' => 'Approval workflow updated successfully.',
            'workflow' => $workflow,
        ]);
    }

    public function destroy(Request $request, int $approvalWorkflow)
    {
        $this->authorizeManager($request);

        $workflow = ApprovalWorkflow::query()
            ->where('organization_id', $this->organizationId($request))
            ->findOrFail($approvalWorkflow);

        $hasHistory = DB::table('purchase_request_approvals')
            ->where('workflow_id', $workflow->id)
            ->exists();

        if ($hasHistory) {
            return response()->json([
                'message' => 'This workflow cannot be deleted because it has approval history. Deactivate it instead.',
            ], 409);
        }

        $workflow->delete();

        return response()->json([
            'message' => 'Approval workflow deleted successfully.',
        ]);
    }
}
