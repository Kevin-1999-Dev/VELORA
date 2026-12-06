<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Presentation\Http\Controllers\BrandController;

Route::middleware(['auth:sanctum', 'can:admin'])->group(function (): void {
    Route::post('/admin/brands', [BrandController::class, 'store'])->name('v1.admin.brands.store');
});
