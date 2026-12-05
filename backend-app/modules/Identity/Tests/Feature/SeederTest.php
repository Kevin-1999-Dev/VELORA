<?php

namespace Modules\Identity\Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Eloquent\RoleModel;
use Modules\Identity\Infrastructure\Eloquent\UserModel;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_create_two_roles_and_five_users_with_the_expected_role_assignment(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, RoleModel::query()->count());
        $this->assertSame(5, UserModel::query()->count());
        $this->assertSame(2, UserModel::query()->whereHas('role', fn ($query) => $query->where('name', 'admin'))->count());
        $this->assertSame(3, UserModel::query()->whereHas('role', fn ($query) => $query->where('name', 'user'))->count());
    }

    public function test_seeded_accounts_use_the_documented_credentials(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['admin1@velora.test', 'admin2@velora.test', 'user1@velora.test', 'user2@velora.test', 'user3@velora.test'] as $email) {
            $this->assertTrue(UserModel::query()->where('email', $email)->exists());
        }
    }
}
