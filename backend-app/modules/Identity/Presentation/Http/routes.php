<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Presentation\Http\Controllers\AuthController;

Route::middleware('throttle:6,1')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->name('v1.login');
});
