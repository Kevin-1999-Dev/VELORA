<?php

namespace Modules\Catalog\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Catalog\Domain\Repositories\BrandRepository;
use Modules\Catalog\Infrastructure\Repositories\EloquentBrandRepository;

class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BrandRepository::class, EloquentBrandRepository::class);
    }
}
