<?php

namespace Modules\Identity\Infrastructure\Adapters;

use Laravel\Sanctum\PersonalAccessToken;
use Modules\Identity\Application\Ports\AccessTokenRevoker;

final class SanctumAccessTokenRevoker implements AccessTokenRevoker
{
    public function revoke(int $tokenId, int $userId): void
    {
        PersonalAccessToken::query()
            ->where('id', $tokenId)
            ->where('tokenable_id', $userId)
            ->first()
            ?->delete();
    }
}
