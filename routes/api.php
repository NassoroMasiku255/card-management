<?php

use App\Http\Controllers\Api\MobileAuthController;
use App\Http\Controllers\Api\MobileScannerController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/login', [MobileAuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [MobileAuthController::class, 'me']);
        Route::post('/logout', [MobileAuthController::class, 'logout']);

        Route::get('/events', [MobileScannerController::class, 'events']);
        Route::get('/events/{event}', [MobileScannerController::class, 'show']);
        Route::post('/events/{event}/verify', [MobileScannerController::class, 'verify'])->middleware('throttle:120,1');
        Route::post('/events/{event}/check-in', [MobileScannerController::class, 'checkIn'])->middleware('throttle:120,1');
    });
});
