<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(string $name = 'Test Organization'): array
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'status' => 'active',
        ]);

        $organization->users()->attach($user->id, [
            'role' => 'Organization Admin',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return [$user, $organization];
    }

    private function actingAsOrganization(User $user, Organization $organization): static
    {
        return $this->actingAs($user)->withHeader(
            'X-Organization-Id',
            (string) $organization->id
        );
    }

    private function supplierPayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_code' => 'SUP-001',
            'name' => 'Atlas Technologies',
            'contact_name' => 'Ahmed',
            'email' => 'contact@atlas.example',
            'phone' => '+212600000000',
            'city' => 'Casablanca',
            'country' => 'Morocco',
            'payment_terms' => '30 days',
            'status' => 'active',
        ], $overrides);
    }

    public function test_organization_member_can_create_supplier(): void
    {
        [$user, $organization] = $this->createWorkspace();

        $response = $this->actingAsOrganization($user, $organization)
            ->postJson('/api/v1/suppliers', $this->supplierPayload());

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Atlas Technologies')
            ->assertJsonPath('data.organization_id', $organization->id);

        $this->assertDatabaseHas('suppliers', [
            'organization_id' => $organization->id,
            'supplier_code' => 'SUP-001',
            'name' => 'Atlas Technologies',
        ]);
    }

    public function test_supplier_list_is_limited_to_current_organization(): void
    {
        [$user, $organizationA] = $this->createWorkspace('Organization A');
        [, $organizationB] = $this->createWorkspace('Organization B');

        Supplier::create([
            'organization_id' => $organizationA->id,
            'supplier_code' => 'A-001',
            'name' => 'Supplier A',
        ]);

        Supplier::create([
            'organization_id' => $organizationB->id,
            'supplier_code' => 'B-001',
            'name' => 'Supplier B',
        ]);

        $response = $this->actingAsOrganization($user, $organizationA)
            ->getJson('/api/v1/suppliers');

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Supplier A'])
            ->assertJsonMissing(['name' => 'Supplier B']);
    }

    public function test_user_cannot_view_supplier_from_another_organization(): void
    {
        [$user, $organizationA] = $this->createWorkspace('Organization A');
        [, $organizationB] = $this->createWorkspace('Organization B');

        $supplier = Supplier::create([
            'organization_id' => $organizationB->id,
            'supplier_code' => 'B-001',
            'name' => 'Private Supplier',
        ]);

        $this->actingAsOrganization($user, $organizationA)
            ->getJson("/api/v1/suppliers/{$supplier->id}")
            ->assertNotFound();
    }

    public function test_supplier_code_must_be_unique_inside_organization(): void
    {
        [$user, $organization] = $this->createWorkspace();

        Supplier::create([
            'organization_id' => $organization->id,
            'supplier_code' => 'SUP-001',
            'name' => 'Existing Supplier',
        ]);

        $this->actingAsOrganization($user, $organization)
            ->postJson('/api/v1/suppliers', $this->supplierPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_code']);
    }

    public function test_member_can_update_and_soft_delete_own_organization_supplier(): void
    {
        [$user, $organization] = $this->createWorkspace();

        $supplier = Supplier::create([
            'organization_id' => $organization->id,
            'supplier_code' => 'SUP-001',
            'name' => 'Old Supplier Name',
        ]);

        $this->actingAsOrganization($user, $organization)
            ->putJson("/api/v1/suppliers/{$supplier->id}", [
                'name' => 'Updated Supplier Name',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Supplier Name');

        $this->actingAsOrganization($user, $organization)
            ->deleteJson("/api/v1/suppliers/{$supplier->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('suppliers', [
            'id' => $supplier->id,
        ]);
    }
}