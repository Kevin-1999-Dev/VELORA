<?php

use App\Providers\AppServiceProvider;
use Modules\Identity\Infrastructure\Providers\IdentityServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
];
