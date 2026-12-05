<?php

namespace Modules\Identity\Domain\Exceptions;

use DomainException;

final class RoleNotFound extends DomainException
{
    public static function forName(string $name): self
    {
        return new self("Role [{$name}] does not exist. Seed the roles before creating users.");
    }
}
