<?php

use App\Http\Controllers\Homeroom\HomeroomController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two_factor.admin', 'role:homeroom_teacher|admin'])
    ->prefix('my-class')
    ->name('homeroom.')
    ->group(function (): void {
        Route::get('students', [HomeroomController::class, 'students'])->name('students.index');
        Route::get('attendance', [HomeroomController::class, 'attendance'])->name('attendance.index');
        Route::post('attendance/excused', [HomeroomController::class, 'storeExcused'])->name('attendance.excused');
        Route::post('attendance/manual', [HomeroomController::class, 'storeManual'])->name('attendance.manual');
        Route::put('attendance/{attendance}', [HomeroomController::class, 'updateAttendance'])->name('attendance.update');
        Route::patch('attendance/{attendance}/confirm-early-leave', [HomeroomController::class, 'confirmEarlyLeave'])
            ->name('attendance.confirm-early-leave');
        Route::patch('attendance/{attendance}/confirm-not-checked-in', [HomeroomController::class, 'confirmNotCheckedIn'])
            ->name('attendance.confirm-not-checked-in');
        Route::patch('attendance/{attendance}/excuse-late', [HomeroomController::class, 'excuseLate'])
            ->name('attendance.excuse-late');
    });
