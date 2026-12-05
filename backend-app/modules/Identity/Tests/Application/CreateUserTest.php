<?php

use Modules\Identity\Application\Commands\CreateUser;
use Modules\Identity\Application\Commands\CreateUserCommand;
use Modules\Identity\Application\Ports\PasswordHasher;
use Modules\Identity\Domain\Entities\Role;
use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Domain\Exceptions\DuplicateEmail;
use Modules\Identity\Domain\Exceptions\RoleNotFound;
use Modules\Identity\Domain\Repositories\RoleRepository;
use Modules\Identity\Domain\Repositories\UserRepository;
use Modules\Identity\Domain\ValueObjects\Email;
use Modules\Identity\Domain\ValueObjects\RoleName;

final class InMemoryRoleRepository implements RoleRepository
{
    /** @var array<string, Role> */
    private array $roles = [];

    public function findByName(RoleName $name): ?Role
    {
        return $this->roles[$name->value] ?? null;
    }

    public function save(Role $role): Role
    {
        $saved = $role->withId(count($this->roles) + 1);
        $this->roles[$saved->name->value] = $saved;

        return $saved;
    }
}

final class InMemoryUserRepository implements UserRepository
{
    /** @var array<string, User> */
    private array $users = [];

    public function findByEmail(Email $email): ?User
    {
        return $this->users[$email->value] ?? null;
    }

    public function save(User $user): User
    {
        $saved = $user->withId(count($this->users) + 1);
        $this->users[$saved->email->value] = $saved;

        return $saved;
    }
}

final class FakePasswordHasher implements PasswordHasher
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

function makeCreateUser(InMemoryUserRepository $users, InMemoryRoleRepository $roles): CreateUser
{
    return new CreateUser($users, $roles, new FakePasswordHasher);
}

test('creates a user with the requested role', function () {
    $roles = new InMemoryRoleRepository;
    $roles->save(Role::create(RoleName::fromString('admin'), 'Administrator'));
    $users = new InMemoryUserRepository;

    $user = makeCreateUser($users, $roles)->handle(
        new CreateUserCommand('Admin One', 'admin1@velora.test', 'password', 'admin'),
    );

    expect($user->id)->toBe(1)
        ->and($user->email->value)->toBe('admin1@velora.test')
        ->and($user->passwordHash)->toBe('hashed:password')
        ->and($user->hasRole(RoleName::fromString('admin')))->toBeTrue()
        ->and($users->findByEmail(Email::fromString('admin1@velora.test')))->not->toBeNull();
});

test('rejects a duplicate email', function () {
    $roles = new InMemoryRoleRepository;
    $roles->save(Role::create(RoleName::fromString('user'), 'User'));
    $users = new InMemoryUserRepository;
    $useCase = makeCreateUser($users, $roles);

    $useCase->handle(new CreateUserCommand('User One', 'user1@velora.test', 'password', 'user'));
    $useCase->handle(new CreateUserCommand('User Two', 'user1@velora.test', 'password', 'user'));
})->throws(DuplicateEmail::class);

test('rejects a user when the role does not exist', function () {
    $useCase = makeCreateUser(new InMemoryUserRepository, new InMemoryRoleRepository);

    $useCase->handle(new CreateUserCommand('User One', 'user1@velora.test', 'password', 'user'));
})->throws(RoleNotFound::class);
