<?php

namespace Modules\Identity\Application\Commands;

use Modules\Identity\Domain\Entities\Role;
use Modules\Identity\Domain\Repositories\RoleRepository;
use Modules\Identity\Domain\ValueObjects\RoleName;

final class CreateRole
{
    public function __construct(private readonly RoleRepository $roles) {}

    public function handle(CreateRoleCommand $command): Role
    {
        $name = RoleName::fromString($command->name);

        return $this->roles->findByName($name)
            ?? $this->roles->save(Role::create($name, $command->displayName));
    }
}
