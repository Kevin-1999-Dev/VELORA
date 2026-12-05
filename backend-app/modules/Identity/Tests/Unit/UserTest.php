<?php

use Modules\Identity\Domain\Entities\Role;
use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Domain\ValueObjects\Email;
use Modules\Identity\Domain\ValueObjects\RoleName;

test('a user reports the role assigned to it', function () {
    $role = new Role(null, RoleName::fromString('admin'), 'Administrator');
    $user = new User(null, 'Admin One', Email::fromString('admin1@velora.test'), 'hashed-password', $role);

    expect($user->hasRole(RoleName::fromString('admin')))->toBeTrue()
        ->and($user->hasRole(RoleName::fromString('user')))->toBeFalse();
});
