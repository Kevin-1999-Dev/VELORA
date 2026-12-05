<?php

namespace Modules\Identity\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Modules\Identity\Application\Commands\AuthenticateUser;
use Modules\Identity\Application\Commands\AuthenticateUserCommand;
use Modules\Identity\Application\Ports\AccessTokenIssuer;
use Modules\Identity\Domain\Exceptions\InvalidCredentials;
use Modules\Identity\Presentation\Http\Requests\LoginRequest;
use Modules\Identity\Presentation\Http\Resources\UserResource;

final class AuthController
{
    public function __construct(
        private readonly AuthenticateUser $authenticateUser,
        private readonly AccessTokenIssuer $tokens,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $user = $this->authenticateUser->handle(new AuthenticateUserCommand(
                email: $request->string('email')->toString(),
                password: $request->string('password')->toString(),
            ));
        } catch (InvalidCredentials) {
            return response()->json([
                'error' => [
                    'code' => 'invalid_credentials',
                    'message' => 'The provided credentials are incorrect.',
                ],
            ], 401);
        }

        return response()->json([
            'data' => [
                'user' => UserResource::make($user)->resolve(),
                'access_token' => $this->tokens->issue($user, 'api-token'),
                'token_type' => 'Bearer',
                'expires_in' => (int) config('sanctum.expiration'),
            ],
            'meta' => ['request_id' => (string) Str::uuid()],
        ]);
    }
}
