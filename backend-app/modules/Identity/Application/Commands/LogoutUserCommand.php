<?php

namespace Modules\Identity\Application\Commands;

final class LogoutUserCommand
{
    public function __construct(
        public readonly int $tokenId,
        public readonly int $userId,
    ) {}
}
