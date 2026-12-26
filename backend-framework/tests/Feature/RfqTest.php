<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Organization;
use App\Models\PurchaseRequest;
use App\Models\RequestForQuotation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RfqTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(string $name = 'RFQ Test Company'): array
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'status' => 'active',
            'default_currency' => 'MAD',
            'timezone' => 'Africa/Casablanca',
        ]);

        $branch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Head Office',
            'code' => 'HQ-' . strtoupper(substr(uniqid(), -5)),
            'country' => 'Morocco',
            'is_headquarters' => true,
            'status' => 'active',
        ]);

        $department = Department::create([
            'branch_id' => $branch->id,
            'name' => 'Procurement',
            'code' => 'PROC-' . strtoupper(substr(uniqid(), -5)),
            'status' => 'active',
        ]);

        $organization->users()->attach($user->id, [
            'role' => 'Organization Admin',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $branch->users()->attach($user->id, [
            'organization_id' => $organization->id,
            'assigned_by' => null,
        ]);

        return [$user, $organization, $branch, $department];
    }

    private function actingAsOrganization(
        User $user,
        Organization $organization
    ): static {
        return $this->actingAs($user)->withHeader(
            'X-Organization-Id',
            (string) $organization->id
        );
    }

    private function createApprovedRequest(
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
            'title' => 'Purchase of IT Equipment',
            'description' => 'Equipment required by the IT department.',
            'amount' => 5000,
            'currency' => 'MAD',
            'status' => 'Approved',
            'priority' => 'Normal',
        ]);
    }

    private function createSupplier(
        Organization $organization,
        string $code,
        string $name
    ): Supplier {
        return Supplier::create([
            'organization_id' => $organization->id,
            'supplier_code' => $code,
            'name' => $name,
            'email' => strtolower($code) . '@example.com',
            'city' => 'Casablanca',
            'country' => 'Morocco',
            'status' => 'active',
        ]);
    }

    private function rfqPayload(
        PurchaseRequest $purchaseRequest,
        array $supplierIds
    ): array {
        return [
            'purchase_request_id' => $purchaseRequest->id,
            'title' => 'IT Equipment Request for Quotation',
            'description' => 'Request for competitive supplier quotations.',
            'closing_at' => now()->addDays(7)->toDateTimeString(),
            'supplier_ids' => $supplierIds,
            'items' => [
                [
                    'description' => 'Business Laptop',
                    'quantity' => 2,
                    'unit' => 'piece',
                    'specifications' => '16GB RAM, 512GB SSD',
                ],
            ],
        ];
    }

    public function test_organization_can_create_rfq_from_approved_request(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $purchaseRequest = $this->createApprovedRequest(
            $organization,
            $branch,
            $department,
            $user
        );

        $supplier = $this->createSupplier(
            $organization,
            'SUP-001',
            'Atlas Technologies'
        );

        $response = $this->actingAsOrganization($user, $organization)
            ->postJson('/api/v1/rfqs', $this->rfqPayload(
                $purchaseRequest,
                [$supplier->id]
            ));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'IT Equipment Request for Quotation')
            ->assertJsonPath('data.status', 'Draft')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonCount(1, 'data.suppliers');

        $this->assertDatabaseHas('request_for_quotations', [
            'organization_id' => $organization->id,
            'purchase_request_id' => $purchaseRequest->id,
            'status' => 'Draft',
        ]);

        $this->assertDatabaseHas('rfq_supplier', [
            'request_for_quotation_id' => $response->json('data.id'),
            'supplier_id' => $supplier->id,
            'status' => 'Invited',
        ]);
    }

    public function test_rfq_cannot_be_created_from_unapproved_request(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $purchaseRequest = $this->createApprovedRequest(
            $organization,
            $branch,
            $department,
            $user
        );

        $purchaseRequest->update(['status' => 'Pending approval']);

        $supplier = $this->createSupplier(
            $organization,
            'SUP-002',
            'Casablanca Systems'
        );

        $this->actingAsOrganization($user, $organization)
            ->postJson('/api/v1/rfqs', $this->rfqPayload(
                $purchaseRequest,
                [$supplier->id]
            ))
            ->assertNotFound();

        $this->assertDatabaseCount('request_for_quotations', 0);
    }

    public function test_rfq_cannot_invite_supplier_from_another_organization(): void
    {
        [$user, $organizationA, $branch, $department] =
            $this->createWorkspace('Organization A');

        [, $organizationB] = $this->createWorkspace('Organization B');

        $purchaseRequest = $this->createApprovedRequest(
            $organizationA,
            $branch,
            $department,
            $user
        );

        $foreignSupplier = $this->createSupplier(
            $organizationB,
            'FOREIGN-001',
            'Foreign Supplier'
        );

        $this->actingAsOrganization($user, $organizationA)
            ->postJson('/api/v1/rfqs', $this->rfqPayload(
                $purchaseRequest,
                [$foreignSupplier->id]
            ))
            ->assertStatus(422);

        $this->assertDatabaseCount('request_for_quotations', 0);
    }

    public function test_user_cannot_view_rfq_from_another_organization(): void
    {
        [$userA, $organizationA] =
            $this->createWorkspace('Organization A');

        [$userB, $organizationB, $branchB, $departmentB] =
            $this->createWorkspace('Organization B');

        $purchaseRequest = $this->createApprovedRequest(
            $organizationB,
            $branchB,
            $departmentB,
            $userB
        );

        $rfq = RequestForQuotation::create([
            'organization_id' => $organizationB->id,
            'purchase_request_id' => $purchaseRequest->id,
            'branch_id' => $branchB->id,
            'created_by' => $userB->id,
            'reference' => 'RFQ-FOREIGN-' . strtoupper(uniqid()),
            'title' => 'Private RFQ',
            'status' => 'Draft',
        ]);

        $this->actingAsOrganization($userA, $organizationA)
            ->getJson("/api/v1/rfqs/{$rfq->id}")
            ->assertNotFound();
    }

    public function test_rfq_workflow_supports_quotations_comparison_and_award(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $purchaseRequest = $this->createApprovedRequest(
            $organization,
            $branch,
            $department,
            $user
        );

        $supplierA = $this->createSupplier(
            $organization,
            'SUP-A',
            'Atlas Technologies'
        );

        $supplierB = $this->createSupplier(
            $organization,
            'SUP-B',
            'Maghreb Systems'
        );

        $client = $this->actingAsOrganization($user, $organization);

        // 1. Create RFQ.
        $createResponse = $client->postJson(
            '/api/v1/rfqs',
            $this->rfqPayload(
                $purchaseRequest,
                [$supplierA->id, $supplierB->id]
            )
        );

        $createResponse->assertCreated();

        $rfqId = $createResponse->json('data.id');
        $rfqItemId = $createResponse->json('data.items.0.id');

        // 2. Issue RFQ.
        $client->postJson("/api/v1/rfqs/{$rfqId}/issue")
            ->assertOk()
            ->assertJsonPath('data.status', 'Issued');

        // 3. Supplier A submits a quotation.
        $quotationAResponse = $client->postJson(
            "/api/v1/rfqs/{$rfqId}/quotations",
            [
                'supplier_id' => $supplierA->id,
                'payment_terms' => '30 days',
                'delivery_days' => 10,
                'items' => [
                    [
                        'rfq_item_id' => $rfqItemId,
                        'quantity' => 2,
                        'unit_price' => 120,
                    ],
                ],
            ]
        );

        $quotationAResponse->assertCreated();

        $quotationAId = $quotationAResponse->json('data.id');

        // 4. Supplier B submits a cheaper quotation.
        $quotationBResponse = $client->postJson(
            "/api/v1/rfqs/{$rfqId}/quotations",
            [
                'supplier_id' => $supplierB->id,
                'payment_terms' => '15 days',
                'delivery_days' => 5,
                'items' => [
                    [
                        'rfq_item_id' => $rfqItemId,
                        'quantity' => 2,
                        'unit_price' => 100,
                    ],
                ],
            ]
        );

        $quotationBResponse->assertCreated();

        $quotationBId = $quotationBResponse->json('data.id');

        // 5. Verify calculated totals.
        $this->assertEquals(
            240.0,
            (float) DB::table('quotations')
                ->where('id', $quotationAId)
                ->value('total_amount')
        );

        $this->assertEquals(
            200.0,
            (float) DB::table('quotations')
                ->where('id', $quotationBId)
                ->value('total_amount')
        );

        // 6. Verify comparison ordering.
        $comparison = $client->getJson(
            "/api/v1/rfqs/{$rfqId}/comparison"
        );

        $comparison->assertOk()
            ->assertJsonPath('comparison.0.id', $quotationBId)
            ->assertJsonPath('comparison.1.id', $quotationAId);

        // 7. Award supplier A and reject supplier B.
        $client->postJson(
            "/api/v1/rfqs/{$rfqId}/quotations/{$quotationAId}/award"
        )->assertOk()
            ->assertJsonPath('winning_quotation.status', 'Awarded')
            ->assertJsonPath('rfq.status', 'Awarded');

        $this->assertDatabaseHas('quotations', [
            'id' => $quotationAId,
            'status' => 'Awarded',
        ]);

        $this->assertDatabaseHas('quotations', [
            'id' => $quotationBId,
            'status' => 'Rejected',
        ]);

        $this->assertDatabaseHas('request_for_quotations', [
            'id' => $rfqId,
            'status' => 'Awarded',
        ]);
    }
}