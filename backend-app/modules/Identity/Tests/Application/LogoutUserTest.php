<?php

use Modules\Identity\Application\Commands\LogoutUser;
use Modules\Identity\Application\Commands\LogoutUserCommand;
use Modules\Identity\Application\Ports\AccessTokenRevoker;

final class RecordingAccessTokenRevoker implements AccessTokenRevoker
{
    public ?int $tokenId = null;

    public ?int $userId = null;

    public function revoke(int $tokenId, int $userId): void
    {
        $this->tokenId = $tokenId;
        $this->userId = $userId;
    }
}

test('logout revokes the supplied token for the supplied user', function () {
    $revoker = new RecordingAccessTokenRevoker;

    (new LogoutUser($revoker))->handle(new LogoutUserCommand(tokenId: 7, userId: 42));

    expect($revoker->tokenId)->toBe(7)
        ->and($revoker->userId)->toBe(42);
});
