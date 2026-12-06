<?php

namespace Modules\Catalog\Domain\ValueObjects;

use InvalidArgumentException;

final class Slug
{
    private function __construct(public readonly string $value) {}

    public static function fromString(string $value): self
    {
        $normalized = trim(strtolower($value));

        if ($normalized === '') {
            throw new InvalidArgumentException('Slug cannot be empty.');
        }

        return new self($normalized);
    }

    public static function fromName(BrandName $name): self
    {
        $value = (string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name->value));
        $value = trim((string) preg_replace('/-+/', '-', $value), '-');

        if ($value === '') {
            throw new InvalidArgumentException('Brand name cannot produce an empty slug.');
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
