<?php

use App\Http\Controllers\Kiosk\KioskPairingController;
use Illuminate\Support\Facades\Route;

Route::get('kiosk/pair', [KioskPairingController::class, 'create'])->name('kiosk.pair');
Route::post('kiosk/pair', [KioskPairingController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('kiosk.pair.store');

Route::middleware('kiosk.auth')->group(function (): void {
    Route::get('kiosk', [KioskPairingController::class, 'index'])->name('kiosk.index');
});
