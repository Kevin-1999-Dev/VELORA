<?php

namespace Modules\Catalog\Domain\Exceptions;

use DomainException;

final class DuplicateBrand extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self("A brand with slug [{$slug}] already exists.");
    }
}
