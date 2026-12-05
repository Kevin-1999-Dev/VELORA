<?php

namespace Modules\Identity\Infrastructure\Repositories;

use Modules\Identity\Domain\Entities\Role;
use Modules\Identity\Domain\Repositories\RoleRepository;
use Modules\Identity\Domain\ValueObjects\RoleName;
use Modules\Identity\Infrastructure\Eloquent\RoleModel;

final class EloquentRoleRepository implements RoleRepository
{
    public function findByName(RoleName $name): ?Role
    {
        $model = RoleModel::query()->where('name', $name->value)->first();

        return $model === null ? null : $this->toDomain($model);
    }

    public function save(Role $role): Role
    {
        $model = $role->id === null ? new RoleModel : RoleModel::query()->findOrFail($role->id);
        $model->name = $role->name->value;
        $model->display_name = $role->displayName;
        $model->save();

        return $this->toDomain($model);
    }

    private function toDomain(RoleModel $model): Role
    {
        return new Role(
            id: $model->id,
            name: RoleName::fromString($model->name),
            displayName: $model->display_name,
        );
    }
}
