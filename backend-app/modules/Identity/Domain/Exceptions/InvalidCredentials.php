<?php

namespace Modules\Identity\Domain\Exceptions;

use DomainException;

final class InvalidCredentials extends DomainException
{
    public static function create(): self
    {
        return new self('The provided credentials are incorrect.');
    }
}
