<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Presentation\Http\Controllers\AuthController;
use Modules\Identity\Presentation\Http\Controllers\LogoutController;

Route::middleware('throttle:6,1')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->name('v1.login');
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [LogoutController::class, 'logout'])->name('v1.logout');
});
