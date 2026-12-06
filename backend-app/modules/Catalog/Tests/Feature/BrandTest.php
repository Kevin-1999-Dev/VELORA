<?php

namespace Modules\Catalog\Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Infrastructure\Eloquent\BrandModel;
use Modules\Identity\Infrastructure\Eloquent\UserModel;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(string $email): string
    {
        $this->seed(DatabaseSeeder::class);

        return UserModel::query()->where('email', $email)->firstOrFail()->createToken('test')->plainTextToken;
    }

    public function test_admin_can_create_a_brand(): void
    {
        $token = $this->tokenFor('admin1@velora.test');

        $response = $this->withToken($token)->postJson('/api/v1/admin/brands', [
            'name' => 'Nike',
            'description' => 'Just do it.',
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Nike')
            ->assertJsonPath('data.slug', 'nike')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonStructure(['data' => ['id', 'name', 'slug', 'description', 'is_active'], 'meta' => ['request_id']]);

        $this->assertSame(1, BrandModel::query()->count());
    }

    public function test_customer_cannot_create_a_brand(): void
    {
        $token = $this->tokenFor('user1@velora.test');

        $this->withToken($token)->postJson('/api/v1/admin/brands', ['name' => 'Nike'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->postJson('/api/v1/admin/brands', ['name' => 'Nike'])->assertUnauthorized();
    }

    public function test_duplicate_brand_returns_conflict(): void
    {
        $token = $this->tokenFor('admin1@velora.test');

        $this->withToken($token)->postJson('/api/v1/admin/brands', ['name' => 'Adidas'])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/admin/brands', ['name' => 'Adidas'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'brand_exists');
    }

    public function test_invalid_payload_is_rejected(): void
    {
        $token = $this->tokenFor('admin1@velora.test');

        $this->withToken($token)->postJson('/api/v1/admin/brands', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }
}
