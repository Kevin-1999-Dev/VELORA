<?php

namespace Modules\Identity\Infrastructure\Repositories;

use Modules\Identity\Domain\Entities\Role;
use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Domain\Repositories\UserRepository;
use Modules\Identity\Domain\ValueObjects\Email;
use Modules\Identity\Domain\ValueObjects\RoleName;
use Modules\Identity\Infrastructure\Eloquent\UserModel;

final class EloquentUserRepository implements UserRepository
{
    public function findByEmail(Email $email): ?User
    {
        $model = UserModel::query()->where('email', $email->value)->first();

        return $model === null ? null : $this->toDomain($model);
    }

    public function save(User $user): User
    {
        $model = $user->id === null ? new UserModel : UserModel::query()->findOrFail($user->id);

        // The hash is produced by the domain PasswordHasher port; set it raw so
        // the model's "hashed" cast does not hash an already-hashed value again.
        $model->setRawAttributes([
            'name' => $user->name,
            'email' => $user->email->value,
            'password' => $user->passwordHash,
            'role_id' => $user->role->id,
        ], true);
        $model->save();

        return $this->toDomain($model);
    }

    private function toDomain(UserModel $model): User
    {
        $roleModel = $model->relationLoaded('role') ? $model->role : $model->role()->first();

        $role = new Role(
            id: $roleModel->id,
            name: RoleName::fromString($roleModel->name),
            displayName: $roleModel->display_name,
        );

        return new User(
            id: $model->id,
            name: $model->name,
            email: Email::fromString($model->email),
            passwordHash: $model->password,
            role: $role,
        );
    }
}
