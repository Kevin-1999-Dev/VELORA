<?php

namespace Modules\Identity\Application\Ports;

interface AccessTokenRevoker
{
    public function revoke(int $tokenId, int $userId): void;
}
