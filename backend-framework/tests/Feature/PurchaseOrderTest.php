<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Organization;
use App\Models\PurchaseRequest;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(string $name = 'PO Test Company'): array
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
            'description' => 'Equipment required by IT department.',
            'amount' => 5000,
            'currency' => 'MAD',
            'status' => 'Approved',
            'priority' => 'Normal',
        ]);
    }

    private function createSupplier(
        Organization $organization,
        string $code
    ): Supplier {
        return Supplier::create([
            'organization_id' => $organization->id,
            'supplier_code' => $code,
            'name' => 'Supplier ' . $code,
            'email' => strtolower($code) . '@example.com',
            'city' => 'Casablanca',
            'country' => 'Morocco',
            'status' => 'active',
        ]);
    }

    private function createAwardedQuotation(
        User $user,
        Organization $organization,
        Branch $branch,
        Department $department,
        Supplier $supplier
    ): array {
        $purchaseRequest = $this->createApprovedRequest(
            $organization,
            $branch,
            $department,
            $user
        );

        $client = $this->actingAsOrganization($user, $organization);

        $rfqResponse = $client->postJson('/api/v1/rfqs', [
            'purchase_request_id' => $purchaseRequest->id,
            'title' => 'IT Equipment RFQ',
            'description' => 'Request for quotation.',
            'closing_at' => now()->addDays(7)->toDateTimeString(),
            'supplier_ids' => [$supplier->id],
            'items' => [
                [
                    'description' => 'Business Laptop',
                    'quantity' => 2,
                    'unit' => 'piece',
                    'specifications' => '16GB RAM, 512GB SSD',
                ],
            ],
        ]);

        $rfqResponse->assertCreated();

        $rfqId = $rfqResponse->json('data.id');
        $rfqItemId = $rfqResponse->json('data.items.0.id');

        $client->postJson("/api/v1/rfqs/{$rfqId}/issue")
            ->assertOk();

        $quotationResponse = $client->postJson(
            "/api/v1/rfqs/{$rfqId}/quotations",
            [
                'supplier_id' => $supplier->id,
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

        $quotationResponse->assertCreated();

        $quotationId = $quotationResponse->json('data.id');

        $client->postJson(
            "/api/v1/rfqs/{$rfqId}/quotations/{$quotationId}/award"
        )->assertOk();

        return [
            $client,
            $purchaseRequest,
            $rfqId,
            $quotationId,
            $rfqItemId,
        ];
    }

    public function test_purchase_order_is_created_from_awarded_quotation_with_item_snapshot(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $supplier = $this->createSupplier($organization, 'SUP-PO-001');

        [
            $client,
            $purchaseRequest,
            $rfqId,
            $quotationId,
            $rfqItemId,
        ] = $this->createAwardedQuotation(
            $user,
            $organization,
            $branch,
            $department,
            $supplier
        );

        $response = $client->postJson('/api/v1/purchase-orders', [
            'quotation_id' => $quotationId,
            'expected_delivery_date' => now()->addDays(10)->toDateString(),
            'notes' => 'Deliver to head office.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'Draft')
            ->assertJsonPath('data.supplier_id', $supplier->id)
            ->assertJsonPath('data.purchase_request_id', $purchaseRequest->id)
            ->assertJsonPath('data.request_for_quotation_id', $rfqId)
            ->assertJsonPath('data.quotation_id', $quotationId)
            ->assertJsonPath('data.currency', 'MAD')
            ->assertJsonPath('data.subtotal', '240.0000')
            ->assertJsonPath('data.total_amount', '240.0000')
            ->assertJsonCount(1, 'data.items');

        $this->assertDatabaseHas('purchase_orders', [
            'organization_id' => $organization->id,
            'quotation_id' => $quotationId,
            'status' => 'Draft',
        ]);

        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $response->json('data.id'),
            'description' => 'Business Laptop',
            'quantity' => 2,
            'unit_price' => 120,
            'total_price' => 240,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $organization->id,
            'event' => 'purchase_order.created',
            'auditable_type' => PurchaseOrder::class,
            'auditable_id' => $response->json('data.id'),
        ]);
    }

    public function test_same_awarded_quotation_cannot_create_two_purchase_orders(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $supplier = $this->createSupplier($organization, 'SUP-PO-002');

        [$client, , , $quotationId] = $this->createAwardedQuotation(
            $user,
            $organization,
            $branch,
            $department,
            $supplier
        );

        $payload = ['quotation_id' => $quotationId];

        $client->postJson('/api/v1/purchase-orders', $payload)
            ->assertCreated();

        $client->postJson('/api/v1/purchase-orders', $payload)
            ->assertStatus(409);

        $this->assertDatabaseCount('purchase_orders', 1);
    }

    public function test_purchase_order_cannot_be_created_from_unawarded_quotation(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $supplier = $this->createSupplier($organization, 'SUP-PO-003');

        $purchaseRequest = $this->createApprovedRequest(
            $organization,
            $branch,
            $department,
            $user
        );

        $client = $this->actingAsOrganization($user, $organization);

        $rfqResponse = $client->postJson('/api/v1/rfqs', [
            'purchase_request_id' => $purchaseRequest->id,
            'title' => 'Unawarded RFQ',
            'closing_at' => now()->addDays(7)->toDateTimeString(),
            'supplier_ids' => [$supplier->id],
            'items' => [
                [
                    'description' => 'Monitor',
                    'quantity' => 1,
                    'unit' => 'piece',
                ],
            ],
        ]);

        $rfqResponse->assertCreated();

        $rfqId = $rfqResponse->json('data.id');
        $rfqItemId = $rfqResponse->json('data.items.0.id');

        $client->postJson("/api/v1/rfqs/{$rfqId}/issue")
            ->assertOk();

        $quotationResponse = $client->postJson(
            "/api/v1/rfqs/{$rfqId}/quotations",
            [
                'supplier_id' => $supplier->id,
                'items' => [
                    [
                        'rfq_item_id' => $rfqItemId,
                        'quantity' => 1,
                        'unit_price' => 150,
                    ],
                ],
            ]
        );

        $quotationResponse->assertCreated();

        $client->postJson('/api/v1/purchase-orders', [
            'quotation_id' => $quotationResponse->json('data.id'),
        ])->assertNotFound();

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_purchase_order_lifecycle_enforces_valid_transitions(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $supplier = $this->createSupplier($organization, 'SUP-PO-004');

        [$client, , , $quotationId] = $this->createAwardedQuotation(
            $user,
            $organization,
            $branch,
            $department,
            $supplier
        );

        $createResponse = $client->postJson('/api/v1/purchase-orders', [
            'quotation_id' => $quotationId,
        ])->assertCreated();

        $orderId = $createResponse->json('data.id');

        // Draft cannot be acknowledged before issue.
        $client->postJson("/api/v1/purchase-orders/{$orderId}/acknowledge")
            ->assertStatus(422);

        $client->postJson("/api/v1/purchase-orders/{$orderId}/issue")
            ->assertOk()
            ->assertJsonPath('data.status', 'Issued');

        $client->postJson("/api/v1/purchase-orders/{$orderId}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.status', 'Acknowledged');

        $client->postJson("/api/v1/purchase-orders/{$orderId}/start")
            ->assertOk()
            ->assertJsonPath('data.status', 'In Progress');

        $client->postJson("/api/v1/purchase-orders/{$orderId}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'Completed');

        // Completed orders cannot be cancelled.
        $client->postJson("/api/v1/purchase-orders/{$orderId}/cancel", [
            'reason' => 'No longer required',
        ])->assertStatus(422);

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $orderId,
            'status' => 'Completed',
        ]);
    }

    public function test_purchase_order_can_be_cancelled_with_required_reason(): void
    {
        [$user, $organization, $branch, $department] =
            $this->createWorkspace();

        $supplier = $this->createSupplier($organization, 'SUP-PO-005');

        [$client, , , $quotationId] = $this->createAwardedQuotation(
            $user,
            $organization,
            $branch,
            $department,
            $supplier
        );

        $createResponse = $client->postJson('/api/v1/purchase-orders', [
            'quotation_id' => $quotationId,
        ])->assertCreated();

        $orderId = $createResponse->json('data.id');

        $client->postJson("/api/v1/purchase-orders/{$orderId}/cancel", [
            'reason' => 'Budget has been reallocated.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Budget has been reallocated.');

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $orderId,
            'status' => 'Cancelled',
            'cancellation_reason' => 'Budget has been reallocated.',
        ]);
    }

    public function test_user_cannot_view_purchase_order_from_another_organization(): void
    {
        [$userA, $organizationA] =
            $this->createWorkspace('Organization A');

        [$userB, $organizationB, $branchB, $departmentB] =
            $this->createWorkspace('Organization B');

        $supplierB = $this->createSupplier($organizationB, 'SUP-FOREIGN');

        [, , , $quotationId] = $this->createAwardedQuotation(
            $userB,
            $organizationB,
            $branchB,
            $departmentB,
            $supplierB
        );

        $clientB = $this->actingAsOrganization($userB, $organizationB);

        $orderResponse = $clientB->postJson('/api/v1/purchase-orders', [
            'quotation_id' => $quotationId,
        ])->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $this->actingAsOrganization($userA, $organizationA)
            ->getJson("/api/v1/purchase-orders/{$orderId}")
            ->assertNotFound();
    }
}