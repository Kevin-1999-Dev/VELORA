<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Identity\Application\Commands\CreateRole;
use Modules\Identity\Application\Commands\CreateRoleCommand;

class RoleSeeder extends Seeder
{
    use WithoutModelEvents;

    public function __construct(private readonly CreateRole $createRole) {}

    /**
     * Seed the only two supported roles.
     */
    public function run(): void
    {
        $this->createRole->handle(new CreateRoleCommand('admin', 'Administrator'));
        $this->createRole->handle(new CreateRoleCommand('user', 'User'));
    }
}
