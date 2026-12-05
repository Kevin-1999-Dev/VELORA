<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Identity\Application\Commands\CreateUser;
use Modules\Identity\Application\Commands\CreateUserCommand;

class UserSeeder extends Seeder
{
    use WithoutModelEvents;

    public function __construct(private readonly CreateUser $createUser) {}

    /**
     * Seed two admin accounts and three regular user accounts.
     */
    public function run(): void
    {
        $accounts = [
            ['Admin One', 'admin1@velora.test', 'password', 'admin'],
            ['Admin Two', 'admin2@velora.test', 'password', 'admin'],
            ['User One', 'user1@velora.test', 'password', 'user'],
            ['User Two', 'user2@velora.test', 'password', 'user'],
            ['User Three', 'user3@velora.test', 'password', 'user'],
        ];

        foreach ($accounts as [$name, $email, $password, $role]) {
            $this->createUser->handle(new CreateUserCommand($name, $email, $password, $role));
        }
    }
}
