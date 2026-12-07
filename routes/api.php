<?php

use App\Http\Controllers\Api\KioskApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('kiosk')
    ->name('api.kiosk.')
    ->middleware('kiosk.auth')
    ->group(function (): void {
        Route::get('bootstrap', [KioskApiController::class, 'bootstrap'])->name('bootstrap');
        Route::post('tap', [KioskApiController::class, 'tap'])->name('tap');
        Route::post('sync-offline', [KioskApiController::class, 'syncOffline'])->name('sync-offline');
        Route::post('tap/{tapLog:uuid}/photo', [KioskApiController::class, 'uploadPhoto'])->name('tap.photo');
        Route::post('verify-pin', [KioskApiController::class, 'verifyPin'])
            ->middleware('throttle:10,1')
            ->name('verify-pin');
        Route::get('pickups', [KioskApiController::class, 'pickups'])->name('pickups');
    });
