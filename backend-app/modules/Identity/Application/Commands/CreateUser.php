<?php

namespace Modules\Identity\Application\Commands;

use Modules\Identity\Application\Ports\PasswordHasher;
use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Domain\Exceptions\DuplicateEmail;
use Modules\Identity\Domain\Exceptions\RoleNotFound;
use Modules\Identity\Domain\Repositories\RoleRepository;
use Modules\Identity\Domain\Repositories\UserRepository;
use Modules\Identity\Domain\ValueObjects\Email;
use Modules\Identity\Domain\ValueObjects\RoleName;

final class CreateUser
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly PasswordHasher $hasher,
    ) {}

    public function handle(CreateUserCommand $command): User
    {
        $email = Email::fromString($command->email);

        if ($this->users->findByEmail($email) !== null) {
            throw DuplicateEmail::forEmail($email->value);
        }

        $roleName = RoleName::fromString($command->roleName);
        $role = $this->roles->findByName($roleName) ?? throw RoleNotFound::forName($roleName->value);

        $user = new User(
            id: null,
            name: trim($command->name),
            email: $email,
            passwordHash: $this->hasher->hash($command->password),
            role: $role,
        );

        return $this->users->save($user);
    }
}
