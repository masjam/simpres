<?php

use App\Http\Controllers\Teacher\TeacherAttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two_factor.admin', 'role:teacher|admin'])
    ->prefix('assigned-classes')
    ->name('teacher.')
    ->group(function (): void {
        Route::get('attendance', [TeacherAttendanceController::class, 'index'])->name('attendance.index');
        Route::post('attendance/excused', [TeacherAttendanceController::class, 'storeExcused'])->name('attendance.excused');
    });
