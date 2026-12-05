<?php

namespace Modules\Identity\Domain\Exceptions;

use DomainException;

final class DuplicateEmail extends DomainException
{
    public static function forEmail(string $email): self
    {
        return new self("A user with email [{$email}] already exists.");
    }
}
