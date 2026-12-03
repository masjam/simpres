<?php

use App\Http\Controllers\Picket\PicketController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two_factor.admin', 'role:picket_teacher|admin'])
    ->prefix('picket')
    ->name('picket.')
    ->group(function (): void {
        Route::get('today', [PicketController::class, 'today'])->name('today');
        Route::post('attendance/manual', [PicketController::class, 'storeManual'])->name('attendance.manual');
        Route::patch('attendance/{attendance}/late-reason', [PicketController::class, 'recordLateReason'])
            ->name('attendance.late-reason');
        Route::patch('attendance/{attendance}/confirm-early-leave', [PicketController::class, 'confirmEarlyLeave'])
            ->name('attendance.confirm-early-leave');
        Route::patch('attendance/{attendance}/confirm-not-checked-in', [PicketController::class, 'confirmNotCheckedIn'])
            ->name('attendance.confirm-not-checked-in');
    });
