<?php

namespace Modules\Identity\Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_returns_user_role_and_bearer_token(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'admin1@velora.test',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user.role.name', 'admin')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 43200)
            ->assertJsonStructure([
                'data' => ['user' => ['id', 'name', 'email', 'role' => ['name', 'display_name']], 'access_token', 'token_type', 'expires_in'],
                'meta' => ['request_id'],
            ]);

        $this->assertSame(1, PersonalAccessToken::query()->count());
        $this->assertStringContainsString('|', $response->json('data.access_token'));
    }

    public function test_regular_user_can_login(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/v1/login', [
            'email' => 'user1@velora.test',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.role.name', 'user');
    }

    public function test_invalid_credentials_return_a_stable_error_code(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/v1/login', [
            'email' => 'admin1@velora.test',
            'password' => 'wrong-password',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_credentials');

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_invalid_payload_is_rejected(): void
    {
        $this->postJson('/api/v1/login', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->seed(DatabaseSeeder::class);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/api/v1/login', ['email' => 'admin1@velora.test', 'password' => 'wrong'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/v1/login', ['email' => 'admin1@velora.test', 'password' => 'wrong'])
            ->assertStatus(429);
    }
}
