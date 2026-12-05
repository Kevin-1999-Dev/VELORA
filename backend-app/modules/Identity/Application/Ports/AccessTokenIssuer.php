<?php

namespace Modules\Identity\Application\Ports;

use Modules\Identity\Domain\Entities\User;

interface AccessTokenIssuer
{
    public function issue(User $user, string $tokenName): string;
}
