<?php

namespace Tests\Feature;

use App\Models\ApprovalWorkflow;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Organization;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_submission_without_matching_workflow_fails(): void
    {
        $requester = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('No Workflow Company', $requester);

        $purchaseRequest = $this->createRequest(
            $organization,
            $branch,
            $department,
            $requester
        );

        $this->actingAs($requester)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson("/api/v1/purchase-requests/{$purchaseRequest->id}/submit")
            ->assertStatus(422);

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $purchaseRequest->id,
            'status' => 'Draft',
        ]);

        $this->assertDatabaseCount('purchase_request_approvals', 0);
    }

    public function test_approval_steps_must_be_completed_in_sequence(): void
    {
        $requester = User::factory()->create();
        $approver = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Sequential Company', $requester);

        $this->addUserToWorkspace($organization, $branch, $approver);

        $workflow = $this->createWorkflow(
            $organization,
            $branch,
            $department
        );

        $workflow->steps()->createMany([
            [
                'step_order' => 1,
                'name' => 'Manager Approval',
                'approver_role' => 'Employee',
                'is_required' => true,
            ],
            [
                'step_order' => 2,
                'name' => 'Director Approval',
                'approver_role' => 'Employee',
                'is_required' => true,
            ],
        ]);

        $purchaseRequest = $this->createRequest(
            $organization,
            $branch,
            $department,
            $requester
        );

        $this->actingAs($requester)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson("/api/v1/purchase-requests/{$purchaseRequest->id}/submit")
            ->assertOk();

        $approvals = PurchaseRequestApproval::where(
            'purchase_request_id',
            $purchaseRequest->id
        )->orderBy('step_order')->get();

        $this->assertCount(2, $approvals);

        // Trying to approve step 2 before step 1 must fail.
        $this->actingAs($approver)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson(
                "/api/v1/purchase-requests/{$purchaseRequest->id}/approvals/{$approvals[1]->id}/approve"
            )
            ->assertStatus(422);

        // Step 1 approval.
        $this->actingAs($approver)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson(
                "/api/v1/purchase-requests/{$purchaseRequest->id}/approvals/{$approvals[0]->id}/approve"
            )
            ->assertOk();

        $this->assertDatabaseHas('purchase_request_approvals', [
            'id' => $approvals[0]->id,
            'status' => 'Approved',
        ]);

        $this->assertDatabaseHas('purchase_request_approvals', [
            'id' => $approvals[1]->id,
            'status' => 'Pending',
        ]);

        // Step 2 approval.
        $this->actingAs($approver)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson(
                "/api/v1/purchase-requests/{$purchaseRequest->id}/approvals/{$approvals[1]->id}/approve"
            )
            ->assertOk();

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $purchaseRequest->id,
            'status' => 'Approved',
        ]);
    }

    public function test_rejection_cancels_remaining_pending_steps(): void
    {
        $requester = User::factory()->create();
        $approver = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Rejection Company', $requester);

        $this->addUserToWorkspace($organization, $branch, $approver);

        $workflow = $this->createWorkflow(
            $organization,
            $branch,
            $department
        );

        $workflow->steps()->createMany([
            [
                'step_order' => 1,
                'name' => 'Manager Approval',
                'approver_role' => 'Employee',
                'is_required' => true,
            ],
            [
                'step_order' => 2,
                'name' => 'Director Approval',
                'approver_role' => 'Employee',
                'is_required' => true,
            ],
        ]);

        $purchaseRequest = $this->createRequest(
            $organization,
            $branch,
            $department,
            $requester
        );

        $this->actingAs($requester)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson("/api/v1/purchase-requests/{$purchaseRequest->id}/submit")
            ->assertOk();

        $approvals = PurchaseRequestApproval::where(
            'purchase_request_id',
            $purchaseRequest->id
        )->orderBy('step_order')->get();

        $this->actingAs($approver)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson(
                "/api/v1/purchase-requests/{$purchaseRequest->id}/approvals/{$approvals[0]->id}/reject",
                ['comments' => 'Budget is not justified.']
            )
            ->assertOk();

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $purchaseRequest->id,
            'status' => 'Rejected',
        ]);

        $this->assertDatabaseHas('purchase_request_approvals', [
            'id' => $approvals[0]->id,
            'status' => 'Rejected',
        ]);

        $this->assertDatabaseHas('purchase_request_approvals', [
            'id' => $approvals[1]->id,
            'status' => 'Cancelled',
        ]);
    }

    public function test_requester_cannot_approve_own_purchase_request(): void
    {
        $requester = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Self Approval Company', $requester);

        $workflow = $this->createWorkflow(
            $organization,
            $branch,
            $department
        );

        $workflow->steps()->create([
            'step_order' => 1,
            'name' => 'Manager Approval',
            'approver_role' => 'Employee',
            'is_required' => true,
        ]);

        $purchaseRequest = $this->createRequest(
            $organization,
            $branch,
            $department,
            $requester
        );

        $this->actingAs($requester)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson("/api/v1/purchase-requests/{$purchaseRequest->id}/submit")
            ->assertOk();

        $approval = PurchaseRequestApproval::where(
            'purchase_request_id',
            $purchaseRequest->id
        )->firstOrFail();

        $this->actingAs($requester)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson(
                "/api/v1/purchase-requests/{$purchaseRequest->id}/approvals/{$approval->id}/approve"
            )
            ->assertForbidden();

        $this->assertDatabaseHas('purchase_request_approvals', [
            'id' => $approval->id,
            'status' => 'Pending',
        ]);
    }

    public function test_user_with_wrong_role_cannot_approve(): void
    {
        $requester = User::factory()->create();
        $approver = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Wrong Role Company', $requester);

        $this->addUserToWorkspace($organization, $branch, $approver);

        $workflow = $this->createWorkflow(
            $organization,
            $branch,
            $department
        );

        $workflow->steps()->create([
            'step_order' => 1,
            'name' => 'Manager Approval',
            'approver_role' => 'Procurement Manager',
            'is_required' => true,
        ]);

        $purchaseRequest = $this->createRequest(
            $organization,
            $branch,
            $department,
            $requester
        );

        $this->actingAs($requester)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson("/api/v1/purchase-requests/{$purchaseRequest->id}/submit")
            ->assertOk();

        $approval = PurchaseRequestApproval::where(
            'purchase_request_id',
            $purchaseRequest->id
        )->firstOrFail();

        $this->actingAs($approver)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson(
                "/api/v1/purchase-requests/{$purchaseRequest->id}/approvals/{$approval->id}/approve"
            )
            ->assertForbidden();

        $this->assertDatabaseHas('purchase_request_approvals', [
            'id' => $approval->id,
            'status' => 'Pending',
        ]);
    }

    public function test_rejection_requires_a_reason(): void
    {
        $requester = User::factory()->create();
        $approver = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Missing Reason Company', $requester);

        $this->addUserToWorkspace($organization, $branch, $approver);

        $workflow = $this->createWorkflow(
            $organization,
            $branch,
            $department
        );

        $workflow->steps()->create([
            'step_order' => 1,
            'name' => 'Manager Approval',
            'approver_role' => 'Employee',
            'is_required' => true,
        ]);

        $purchaseRequest = $this->createRequest(
            $organization,
            $branch,
            $department,
            $requester
        );

        $this->actingAs($requester)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson("/api/v1/purchase-requests/{$purchaseRequest->id}/submit")
            ->assertOk();

        $approval = PurchaseRequestApproval::where(
            'purchase_request_id',
            $purchaseRequest->id
        )->firstOrFail();

        $this->actingAs($approver)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson(
                "/api/v1/purchase-requests/{$purchaseRequest->id}/approvals/{$approval->id}/reject"
            )
            ->assertStatus(422);

        $this->assertDatabaseHas('purchase_request_approvals', [
            'id' => $approval->id,
            'status' => 'Pending',
        ]);
    }
    private function createWorkspace(string $name, User $user): array
    {
        $organization = Organization::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)),
            'status' => 'active',
            'default_currency' => 'MAD',
            'timezone' => 'Africa/Casablanca',
        ]);

        $branch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Head Office',
            'code' => 'HQ',
            'country' => 'Morocco',
            'is_headquarters' => true,
            'status' => 'active',
        ]);

        $department = Department::create([
            'branch_id' => $branch->id,
            'name' => 'IT',
            'code' => 'IT',
            'status' => 'active',
        ]);

        $this->addUserToWorkspace($organization, $branch, $user);

        return [$organization, $branch, $department];
    }

    private function addUserToWorkspace(
        Organization $organization,
        Branch $branch,
        User $user
    ): void {
        $organization->users()->attach($user->id, [
            'role' => 'Employee',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $branch->users()->attach($user->id, [
            'organization_id' => $organization->id,
            'assigned_by' => null,
        ]);
    }

    private function createWorkflow(
        Organization $organization,
        Branch $branch,
        Department $department
    ): ApprovalWorkflow {
        return ApprovalWorkflow::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'name' => 'Standard Approval',
            'is_active' => true,
        ]);
    }

    private function createRequest(
        Organization $organization,
        Branch $branch,
        Department $department,
        User $user
    ): PurchaseRequest {
        return PurchaseRequest::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'requester_id' => $user->id,
            'reference' => 'PR-' . strtoupper(uniqid()),
            'title' => 'Approval Test Request',
            'amount' => 1500,
            'currency' => 'MAD',
            'status' => 'Draft',
            'priority' => 'Normal',
        ]);
    }
}
