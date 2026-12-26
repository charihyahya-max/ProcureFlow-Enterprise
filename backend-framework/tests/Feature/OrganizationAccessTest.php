<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_header_is_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/v1/purchase-requests')
            ->assertUnprocessable();
    }

    public function test_non_member_cannot_access_an_organization(): void
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Test Organization',
            'slug' => 'test-organization',
            'status' => 'active',
            'default_currency' => 'MAD',
            'timezone' => 'Africa/Casablanca',
        ]);

        $this->actingAs($user)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->getJson('/api/v1/purchase-requests')
            ->assertForbidden();
    }

    public function test_active_member_can_access_their_organization(): void
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Test Organization',
            'slug' => 'test-organization',
            'status' => 'active',
            'default_currency' => 'MAD',
            'timezone' => 'Africa/Casablanca',
        ]);

        $organization->users()->attach($user->id, [
            'role' => 'Employee',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($user)
            ->withHeader('X-Organization-Id', (string) $organization->id)
            ->getJson('/api/v1/purchase-requests')
            ->assertOk();
    }
}