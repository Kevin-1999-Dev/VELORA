<?php

namespace Modules\Identity\Infrastructure\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Application\Ports\AccessTokenIssuer;
use Modules\Identity\Application\Ports\AccessTokenRevoker;
use Modules\Identity\Application\Ports\PasswordHasher;
use Modules\Identity\Domain\Repositories\RoleRepository;
use Modules\Identity\Domain\Repositories\UserRepository;
use Modules\Identity\Infrastructure\Adapters\BcryptPasswordHasher;
use Modules\Identity\Infrastructure\Adapters\SanctumAccessTokenIssuer;
use Modules\Identity\Infrastructure\Adapters\SanctumAccessTokenRevoker;
use Modules\Identity\Infrastructure\Eloquent\UserModel;
use Modules\Identity\Infrastructure\Repositories\EloquentRoleRepository;
use Modules\Identity\Infrastructure\Repositories\EloquentUserRepository;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RoleRepository::class, EloquentRoleRepository::class);
        $this->app->bind(UserRepository::class, EloquentUserRepository::class);
        $this->app->bind(PasswordHasher::class, BcryptPasswordHasher::class);
        $this->app->bind(AccessTokenIssuer::class, SanctumAccessTokenIssuer::class);
        $this->app->bind(AccessTokenRevoker::class, SanctumAccessTokenRevoker::class);
    }

    public function boot(): void
    {
        Gate::define('admin', fn (UserModel $user): bool => $user->role?->name === 'admin');
    }
}
