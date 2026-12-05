<?php

namespace Modules\Identity\Domain\Entities;

use Modules\Identity\Domain\ValueObjects\Email;
use Modules\Identity\Domain\ValueObjects\RoleName;

final class User
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
        public readonly Email $email,
        public readonly string $passwordHash,
        public readonly Role $role,
    ) {}

    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->email, $this->passwordHash, $this->role);
    }

    public function hasRole(RoleName $roleName): bool
    {
        return $this->role->name->equals($roleName);
    }
}
