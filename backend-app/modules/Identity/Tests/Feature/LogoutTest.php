<?php

namespace Modules\Identity\Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    private function loginToken(): string
    {
        $this->seed(DatabaseSeeder::class);

        return $this->postJson('/api/v1/login', [
            'email' => 'admin1@velora.test',
            'password' => 'password',
        ])->json('data.access_token');
    }

    public function test_authenticated_user_can_logout_and_current_token_is_revoked(): void
    {
        $token = $this->loginToken();

        $this->withToken($token)->postJson('/api/v1/logout')
            ->assertOk()
            ->assertJsonPath('data.message', 'Logged out successfully.');

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/v1/logout')->assertUnauthorized();
    }

    public function test_revoked_token_cannot_be_reused(): void
    {
        $token = $this->loginToken();

        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();

        Auth::forgetGuards();

        $this->withToken($token)->postJson('/api/v1/logout')->assertUnauthorized();
    }
}
