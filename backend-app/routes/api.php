<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    require __DIR__.'/../modules/Identity/Presentation/Http/routes.php';
    require __DIR__.'/../modules/Catalog/Presentation/Http/routes.php';
});
