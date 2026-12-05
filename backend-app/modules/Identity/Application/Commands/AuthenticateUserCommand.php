<?php

namespace Modules\Identity\Application\Commands;

final class AuthenticateUserCommand
{
    public function __construct(
        public readonly string $email,
        public readonly string $password,
    ) {}
}
