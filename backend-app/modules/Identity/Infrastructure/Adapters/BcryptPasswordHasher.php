<?php

namespace Modules\Identity\Infrastructure\Adapters;

use Illuminate\Support\Facades\Hash;
use Modules\Identity\Application\Ports\PasswordHasher;

final class BcryptPasswordHasher implements PasswordHasher
{
    public function hash(string $plainPassword): string
    {
        return Hash::make($plainPassword);
    }

    public function verify(string $plainPassword, string $hashedPassword): bool
    {
        return Hash::check($plainPassword, $hashedPassword);
    }
}
