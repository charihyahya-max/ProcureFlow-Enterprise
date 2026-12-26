<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function spaRequest(): static
    {
        return $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_user_can_register_with_a_new_organization(): void
    {
        $response = $this->spaRequest()->postJson('/api/v1/auth/register', [
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
            'organization_name' => 'Test Company',
            'branch_name' => 'Head Office',
            'city' => 'Casablanca',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'admin@example.com')
            ->assertJsonPath('data.organizations.0.role', 'Organization Admin');

        $this->assertDatabaseHas('users', [
            'email' => 'admin@example.com',
        ]);

        $this->assertDatabaseHas('organizations', [
            'name' => 'Test Company',
            'default_currency' => 'MAD',
        ]);

        $this->assertDatabaseHas('branches', [
            'name' => 'Head Office',
            'code' => 'HQ',
        ]);

        $user = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(
            Hash::check('StrongPassword123', $user->password)
        );

        $this->assertDatabaseHas('organization_user', [
            'user_id' => $user->id,
            'role' => 'Organization Admin',
            'status' => 'active',
        ]);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'StrongPassword123',
        ]);

        $this->spaRequest()->postJson('/api/v1/auth/login', [
            'email' => 'login@example.com',
            'password' => 'StrongPassword123',
        ])->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_user_cannot_login_with_invalid_password(): void
    {
        User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'StrongPassword123',
        ]);

        $this->spaRequest()->postJson('/api/v1/auth/login', [
            'email' => 'login@example.com',
            'password' => 'WrongPassword123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_authenticated_user_is_required_to_access_me(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }
}