<?php

use App\Http\Controllers\Picket\PicketCoachingController;
use App\Http\Controllers\Picket\PicketController;
use App\Http\Controllers\Picket\PicketPickupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two_factor.admin', 'role:picket_teacher|admin'])
    ->prefix('picket')
    ->name('picket.')
    ->group(function (): void {
        Route::get('today', [PicketController::class, 'today'])->name('today');
        Route::get('late-students', [PicketController::class, 'lateStudents'])->name('late-students.index');
        Route::patch('late-students/{attendance}/musholla-quran', [PicketController::class, 'toggleMushollaQuran'])
            ->name('late-students.musholla-quran');
        Route::post('attendance/manual', [PicketController::class, 'storeManual'])->name('attendance.manual');
        Route::patch('attendance/{attendance}/late-reason', [PicketController::class, 'recordLateReason'])
            ->name('attendance.late-reason');
        Route::patch('attendance/{attendance}/confirm-early-leave', [PicketController::class, 'confirmEarlyLeave'])
            ->name('attendance.confirm-early-leave');
        Route::patch('attendance/{attendance}/confirm-not-checked-in', [PicketController::class, 'confirmNotCheckedIn'])
            ->name('attendance.confirm-not-checked-in');

        Route::get('coachings', [PicketCoachingController::class, 'index'])->name('coachings.index');
        Route::post('coachings', [PicketCoachingController::class, 'store'])->name('coachings.store');
        Route::patch('coachings/{coaching}', [PicketCoachingController::class, 'update'])->name('coachings.update');

        Route::get('pickups', [PicketPickupController::class, 'index'])->name('pickups.index');
        Route::patch('pickups/{pickup}/confirm', [PicketPickupController::class, 'confirm'])->name('pickups.confirm');
        Route::patch('pickups/{pickup}/cancel', [PicketPickupController::class, 'cancel'])->name('pickups.cancel');
    });
