<?php

namespace Modules\Identity\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Identity\Application\Commands\LogoutUser;
use Modules\Identity\Application\Commands\LogoutUserCommand;

final class LogoutController
{
    public function __construct(private readonly LogoutUser $logoutUser) {}

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($user === null || $token === null) {
            return response()->json([
                'error' => [
                    'code' => 'unauthenticated',
                    'message' => 'Authentication is required.',
                ],
            ], 401);
        }

        $this->logoutUser->handle(new LogoutUserCommand($token->id, $user->id));

        return response()->json([
            'data' => ['message' => 'Logged out successfully.'],
            'meta' => ['request_id' => (string) Str::uuid()],
        ]);
    }
}
