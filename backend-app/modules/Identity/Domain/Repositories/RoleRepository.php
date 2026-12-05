<?php

namespace Modules\Identity\Domain\Repositories;

use Modules\Identity\Domain\Entities\Role;
use Modules\Identity\Domain\ValueObjects\RoleName;

interface RoleRepository
{
    public function findByName(RoleName $name): ?Role;

    public function save(Role $role): Role;
}
