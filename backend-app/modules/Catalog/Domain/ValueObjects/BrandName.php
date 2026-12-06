<?php

namespace Modules\Catalog\Domain\ValueObjects;

use InvalidArgumentException;

final class BrandName
{
    private function __construct(public readonly string $value) {}

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ($normalized === '' || mb_strlen($normalized) > 100) {
            throw new InvalidArgumentException('Brand name must be between 1 and 100 characters.');
        }

        return new self($normalized);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
