<?php

use Modules\Identity\Domain\ValueObjects\Email;

test('email addresses are normalized', function () {
    expect(Email::fromString('  Admin1@Velora.test ')->value)->toBe('admin1@velora.test');
});

test('invalid email addresses are rejected', function () {
    Email::fromString('not-an-email');
})->throws(InvalidArgumentException::class);
