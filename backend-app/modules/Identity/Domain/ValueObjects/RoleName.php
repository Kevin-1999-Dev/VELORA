<?php

namespace Modules\Identity\Domain\ValueObjects;

use InvalidArgumentException;

final class RoleName
{
    public const ADMIN = 'admin';

    public const USER = 'user';

    private function __construct(public readonly string $value) {}

    public static function fromString(string $value): self
    {
        $normalized = strtolower(trim($value));

        if (! in_array($normalized, [self::ADMIN, self::USER], true)) {
            throw new InvalidArgumentException("Unsupported role name [{$value}]. Only 'admin' and 'user' are allowed.");
        }

        return new self($normalized);
    }

    public function isAdmin(): bool
    {
        return $this->value === self::ADMIN;
    }

    public function isUser(): bool
    {
        return $this->value === self::USER;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
