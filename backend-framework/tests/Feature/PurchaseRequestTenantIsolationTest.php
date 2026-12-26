<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ApprovalWorkflow;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Organization;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseRequestTenantIsolationTest extends TestCase
{       
    
public function test_creating_purchase_request_generates_audit_log(): void
{
    $user = User::factory()->create();

    [$organization, $branch, $department] =
        $this->createWorkspace('Company Audit Create', $user);

    $this->actingAs($user)
        ->withHeader('X-Organization-Id', (string) $organization->id)
        ->postJson('/api/v1/purchase-requests', [
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'title' => 'Audit Test Request',
            'amount' => 2500,
            'priority' => 'High',
        ])
        ->assertCreated();

    $log = AuditLog::where('organization_id', $organization->id)
        ->where('event', 'purchase_request.created')
        ->first();

    $this->assertNotNull($log);
    $this->assertEquals($user->id, $log->user_id);
    $this->assertEquals('Audit Test Request', $log->new_values['title']);
    $this->assertEquals('Draft', $log->new_values['status']);
}

public function test_updating_purchase_request_generates_audit_log(): void
{
    $user = User::factory()->create();

    [$organization, $branch, $department] =
        $this->createWorkspace('Company Audit Update', $user);

    $record = $this->createRequest(
        $organization,
        $branch,
        $department,
        $user,
        'Original Title'
    );

    $this->actingAs($user)
        ->withHeader('X-Organization-Id', (string) $organization->id)
        ->patchJson('/api/v1/purchase-requests/' . $record->id, [
            'title' => 'Updated Title',
            'amount' => 3000,
        ])
        ->assertOk();

    $log = AuditLog::where('auditable_id', $record->id)
        ->where('event', 'purchase_request.updated')
        ->first();

    $this->assertNotNull($log);
    $this->assertEquals('Original Title', $log->old_values['title']);
    $this->assertEquals('Updated Title', $log->new_values['title']);
}

public function test_deleting_purchase_request_generates_audit_log(): void
{
    $user = User::factory()->create();

    [$organization, $branch, $department] =
        $this->createWorkspace('Company Audit Delete', $user);

    $record = $this->createRequest(
        $organization,
        $branch,
        $department,
        $user,
        'Request To Delete'
    );

    $this->actingAs($user)
        ->withHeader('X-Organization-Id', (string) $organization->id)
        ->deleteJson('/api/v1/purchase-requests/' . $record->id)
        ->assertNoContent();

    $log = AuditLog::where('auditable_id', $record->id)
        ->where('event', 'purchase_request.deleted')
        ->first();

    $this->assertNotNull($log);
    $this->assertEquals('Request To Delete', $log->old_values['title']);
    $this->assertSoftDeleted('purchase_requests', [
        'id' => $record->id,
    ]);
}

public function test_submitting_purchase_request_generates_audit_log(): void
{
    $user = User::factory()->create();

    [$organization, $branch, $department] =
        $this->createWorkspace('Company Audit Submit', $user);

    $record = $this->createRequest(
        $organization,
        $branch,
        $department,
        $user,
        'Request To Submit'
    );

    $this->createMatchingApprovalWorkflow(
        $organization,
        $branch,
        $department
    );

    $this->actingAs($user)
        ->withHeader('X-Organization-Id', (string) $organization->id)
        ->postJson('/api/v1/purchase-requests/' . $record->id . '/submit')
        ->assertOk();

    $log = AuditLog::where('auditable_id', $record->id)
        ->where('event', 'purchase_request.submitted')
        ->first();

    $this->assertNotNull($log);
    $this->assertEquals('Draft', $log->old_values['status']);
    $this->assertEquals(
        'Pending approval',
        $log->new_values['status']
    );
}

    use RefreshDatabase;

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

    private function createRequest(
        Organization $organization,
        Branch $branch,
        Department $department,
        User $user,
        string $title
    ): PurchaseRequest {
        return PurchaseRequest::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'requester_id' => $user->id,
            'reference' => 'PR-' . strtoupper(uniqid()),
            'title' => $title,
            'amount' => 1500,
            'currency' => 'MAD',
            'status' => 'Draft',
            'priority' => 'Normal',
        ]);
    }


    private function createMatchingApprovalWorkflow(
        Organization $organization,
        Branch $branch,
        Department $department
    ): ApprovalWorkflow {
        $workflow = ApprovalWorkflow::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'name' => 'Standard Approval',
            'is_active' => true,
        ]);

        $workflow->steps()->create([
            'step_order' => 1,
            'name' => 'Manager Approval',
            'approver_role' => 'Employee',
            'is_required' => true,
        ]);

        return $workflow;
    }
    public function test_user_sees_only_requests_from_assigned_branches(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        [$orgA, $branchA, $departmentA] =
            $this->createWorkspace('Company A', $userA);

        [$orgB, $branchB, $departmentB] =
            $this->createWorkspace('Company B', $userB);

        $requestA = $this->createRequest(
            $orgA, $branchA, $departmentA, $userA, 'Company A Request'
        );

        $this->createRequest(
            $orgB, $branchB, $departmentB, $userB, 'Company B Request'
        );

        $this->actingAs($userA)
            ->withHeader('X-Organization-Id', (string) $orgA->id)
            ->getJson('/api/v1/purchase-requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $requestA->id);
    }

    public function test_user_cannot_view_another_organizations_request(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        [$orgA] = $this->createWorkspace('Company A', $userA);

        [$orgB, $branchB, $departmentB] =
            $this->createWorkspace('Company B', $userB);

        $foreignRequest = $this->createRequest(
            $orgB, $branchB, $departmentB, $userB, 'Private Request'
        );

        $this->actingAs($userA)
            ->withHeader('X-Organization-Id', (string) $orgA->id)
            ->getJson('/api/v1/purchase-requests/' . $foreignRequest->id)
            ->assertNotFound();
    }

    public function test_user_cannot_create_request_in_unassigned_branch(): void
    {
        $user = User::factory()->create();

        [$organization] =
            $this->createWorkspace('Company A', $user);

        $branchB = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Other Branch',
            'code' => 'BR2',
            'country' => 'Morocco',
            'is_headquarters' => false,
            'status' => 'active',
        ]);

        $departmentB = Department::create([
            'branch_id' => $branchB->id,
            'name' => 'Finance',
            'code' => 'FIN',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson('/api/v1/purchase-requests', [
                'branch_id' => $branchB->id,
                'department_id' => $departmentB->id,
                'title' => 'Unauthorized Request',
                'amount' => 500,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('purchase_requests', [
            'title' => 'Unauthorized Request',
        ]);
    }

    public function test_user_cannot_update_another_users_request_in_same_branch(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Company A', $owner);

        $this->addUserToWorkspace($organization, $branch, $otherUser);

        $record = $this->createRequest(
            $organization, $branch, $department, $owner, 'Original Request'
        );

        $this->actingAs($otherUser)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->patchJson('/api/v1/purchase-requests/' . $record->id, [
                'title' => 'Hacked Request',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $record->id,
            'title' => 'Original Request',
        ]);
    }

    public function test_user_cannot_delete_another_users_request_in_same_branch(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Company A', $owner);

        $this->addUserToWorkspace($organization, $branch, $otherUser);

        $record = $this->createRequest(
            $organization, $branch, $department, $owner, 'Protected Request'
        );

        $this->actingAs($otherUser)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->deleteJson('/api/v1/purchase-requests/' . $record->id)
            ->assertForbidden();

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $record->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_cannot_submit_another_users_request_in_same_branch(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Company A', $owner);

        $this->addUserToWorkspace($organization, $branch, $otherUser);

        $record = $this->createRequest(
            $organization, $branch, $department, $owner, 'Protected Request'
        );

        $this->actingAs($otherUser)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson('/api/v1/purchase-requests/' . $record->id . '/submit')
            ->assertForbidden();

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $record->id,
            'status' => 'Draft',
        ]);
    }

    public function test_owner_can_update_and_submit_draft_but_cannot_edit_or_delete_after_submission(): void
    {
        $owner = User::factory()->create();

        [$organization, $branch, $department] =
            $this->createWorkspace('Company A', $owner);

        $record = $this->createRequest(
            $organization, $branch, $department, $owner, 'Original Request'
        );

        $this->createMatchingApprovalWorkflow(
            $organization,
            $branch,
            $department
        );

        $this->actingAs($owner)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->patchJson('/api/v1/purchase-requests/' . $record->id, [
                'title' => 'Updated Request',
                'amount' => 2000,
            ])
            ->assertOk()
            ->assertJsonPath('title', 'Updated Request');

        $this->actingAs($owner)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->postJson('/api/v1/purchase-requests/' . $record->id . '/submit')
            ->assertOk()
            ->assertJsonPath('purchase_request.status', 'Pending approval');

        $this->actingAs($owner)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->patchJson('/api/v1/purchase-requests/' . $record->id, [
                'title' => 'Late Update',
            ])
            ->assertStatus(422);

        $this->actingAs($owner)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->deleteJson('/api/v1/purchase-requests/' . $record->id)
            ->assertStatus(422);

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $record->id,
            'title' => 'Updated Request',
            'status' => 'Pending approval',
        ]);
    }
}


