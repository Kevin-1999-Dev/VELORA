<?php

use Modules\Identity\Application\Commands\AuthenticateUser;
use Modules\Identity\Application\Commands\AuthenticateUserCommand;
use Modules\Identity\Application\Ports\PasswordHasher;
use Modules\Identity\Domain\Entities\Role;
use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Domain\Exceptions\InvalidCredentials;
use Modules\Identity\Domain\Repositories\UserRepository;
use Modules\Identity\Domain\ValueObjects\Email;
use Modules\Identity\Domain\ValueObjects\RoleName;

final class AuthInMemoryUserRepository implements UserRepository
{
    public function __construct(private readonly ?User $user = null) {}

    public function findByEmail(Email $email): ?User
    {
        return $this->user !== null && $this->user->email->equals($email) ? $this->user : null;
    }

    public function save(User $user): User
    {
        return $user;
    }
}

final class AuthFakePasswordHasher implements PasswordHasher
{
    public function hash(string $plainPassword): string
    {
        return 'hashed:'.$plainPassword;
    }

    public function verify(string $plainPassword, string $hashedPassword): bool
    {
        return $hashedPassword === 'hashed:'.$plainPassword;
    }
}

function makeAuthUser(string $roleName): User
{
    return new User(
        id: 1,
        name: 'Admin One',
        email: Email::fromString('admin1@velora.test'),
        passwordHash: 'hashed:password',
        role: new Role(1, RoleName::fromString($roleName), 'Administrator'),
    );
}

function makeAuthenticateUser(?User $user): AuthenticateUser
{
    return new AuthenticateUser(new AuthInMemoryUserRepository($user), new AuthFakePasswordHasher);
}

test('authenticates valid credentials', function () {
    $user = makeAuthUser('admin');

    $result = makeAuthenticateUser($user)->handle(new AuthenticateUserCommand('admin1@velora.test', 'password'));

    expect($result->email->value)->toBe('admin1@velora.test')
        ->and($result->hasRole(RoleName::fromString('admin')))->toBeTrue();
});

test('rejects an incorrect password', function () {
    makeAuthenticateUser(makeAuthUser('admin'))->handle(new AuthenticateUserCommand('admin1@velora.test', 'wrong'));
})->throws(InvalidCredentials::class);

test('rejects an unknown email', function () {
    makeAuthenticateUser(null)->handle(new AuthenticateUserCommand('unknown@velora.test', 'password'));
})->throws(InvalidCredentials::class);
