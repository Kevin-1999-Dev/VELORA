<?php

namespace Modules\Identity\Application\Ports;

interface PasswordHasher
{
    public function hash(string $plainPassword): string;
}
