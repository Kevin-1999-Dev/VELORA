<?php

namespace Modules\Identity\Domain\Entities;

use Modules\Identity\Domain\ValueObjects\RoleName;

final class Role
{
    public function __construct(
        public readonly ?int $id,
        public readonly RoleName $name,
        public readonly string $displayName,
    ) {}

    public static function create(RoleName $name, string $displayName): self
    {
        return new self(null, $name, $displayName);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->displayName);
    }

    public function isAdmin(): bool
    {
        return $this->name->isAdmin();
    }

    public function isUser(): bool
    {
        return $this->name->isUser();
    }
}
