<?php

use Modules\Identity\Domain\ValueObjects\RoleName;

test('only admin and user role names are allowed', function () {
    expect(RoleName::fromString('admin')->value)->toBe('admin')
        ->and(RoleName::fromString('USER')->value)->toBe('user')
        ->and(RoleName::fromString(' Admin ')->isAdmin())->toBeTrue()
        ->and(RoleName::fromString('user')->isUser())->toBeTrue();
});

test('unsupported role names are rejected', function () {
    RoleName::fromString('manager');
})->throws(InvalidArgumentException::class);
