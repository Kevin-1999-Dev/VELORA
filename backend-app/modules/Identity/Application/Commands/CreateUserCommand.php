<?php

namespace Modules\Identity\Application\Commands;

final class CreateUserCommand
{
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly string $password,
        public readonly string $roleName,
    ) {}
}
