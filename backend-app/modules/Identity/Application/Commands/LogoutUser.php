<?php

namespace Modules\Identity\Application\Commands;

use Modules\Identity\Application\Ports\AccessTokenRevoker;

final class LogoutUser
{
    public function __construct(private readonly AccessTokenRevoker $revoker) {}

    public function handle(LogoutUserCommand $command): void
    {
        $this->revoker->revoke($command->tokenId, $command->userId);
    }
}
