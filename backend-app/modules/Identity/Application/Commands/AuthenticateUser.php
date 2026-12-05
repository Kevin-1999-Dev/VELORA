<?php

namespace Modules\Identity\Application\Commands;

use Modules\Identity\Application\Ports\PasswordHasher;
use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Domain\Exceptions\InvalidCredentials;
use Modules\Identity\Domain\Repositories\UserRepository;
use Modules\Identity\Domain\ValueObjects\Email;

final class AuthenticateUser
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
    ) {}

    public function handle(AuthenticateUserCommand $command): User
    {
        $email = Email::fromString($command->email);
        $user = $this->users->findByEmail($email);

        if ($user === null || ! $this->hasher->verify($command->password, $user->passwordHash)) {
            throw InvalidCredentials::create();
        }

        return $user;
    }
}
