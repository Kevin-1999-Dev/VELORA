<?php

namespace Modules\Identity\Infrastructure\Adapters;

use Modules\Identity\Application\Ports\AccessTokenIssuer;
use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Infrastructure\Eloquent\UserModel;

final class SanctumAccessTokenIssuer implements AccessTokenIssuer
{
    public function issue(User $user, string $tokenName): string
    {
        $model = UserModel::query()->findOrFail($user->id);

        return $model->createToken($tokenName)->plainTextToken;
    }
}
