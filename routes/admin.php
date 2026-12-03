<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\AttendanceScheduleController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\CoachingRuleController;
use App\Http\Controllers\Admin\CoachingTypeController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\KioskDeviceController;
use App\Http\Controllers\Admin\ParentController;
use App\Http\Controllers\Admin\RfidCardController;
use App\Http\Controllers\Admin\SchoolSettingController;
use App\Http\Controllers\Admin\SemesterController;
use App\Http\Controllers\Admin\SpecialScheduleController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\TeacherController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two_factor.admin', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::resource('academic-years', AcademicYearController::class)->except(['create', 'show', 'edit']);
        Route::post('academic-years/{academic_year}/activate', [AcademicYearController::class, 'activate'])
            ->name('academic-years.activate');

        Route::resource('semesters', SemesterController::class)->except(['create', 'show', 'edit']);
        Route::post('semesters/{semester}/activate', [SemesterController::class, 'activate'])
            ->name('semesters.activate');

        Route::resource('classrooms', ClassroomController::class)->except(['create', 'show', 'edit']);

        Route::resource('teachers', TeacherController::class)->except(['create', 'show', 'edit']);

        Route::get('students/import', [StudentImportController::class, 'index'])->name('students.import.index');
        Route::get('students/import/template', [StudentImportController::class, 'template'])->name('students.import.template');
        Route::post('students/import/preview', [StudentImportController::class, 'preview'])->name('students.import.preview');
        Route::post('students/import', [StudentImportController::class, 'store'])->name('students.import.store');

        Route::get('students/promote', [StudentController::class, 'promoteIndex'])->name('students.promote.index');
        Route::post('students/promote', [StudentController::class, 'promote'])->name('students.promote.store');

        Route::resource('students', StudentController::class)->except(['create', 'show', 'edit']);

        Route::get('rfid-cards/bulk-register', [RfidCardController::class, 'bulkIndex'])->name('rfid-cards.bulk.index');
        Route::post('rfid-cards/bulk-register', [RfidCardController::class, 'bulkStore'])->name('rfid-cards.bulk.store');
        Route::patch('rfid-cards/{rfid_card}/status', [RfidCardController::class, 'updateStatus'])->name('rfid-cards.status');
        Route::resource('rfid-cards', RfidCardController::class)->only(['index', 'store', 'destroy']);

        Route::resource('schedules', AttendanceScheduleController::class)->only(['index', 'store', 'destroy']);
        Route::resource('special-schedules', SpecialScheduleController::class)->except(['create', 'show', 'edit']);
        Route::resource('coaching-types', CoachingTypeController::class)->except(['create', 'show', 'edit']);
        Route::resource('coaching-rules', CoachingRuleController::class)->except(['create', 'show', 'edit']);
        Route::post('holidays/sync', [HolidayController::class, 'sync'])->name('holidays.sync');
        Route::post('holidays/range', [HolidayController::class, 'storeRange'])->name('holidays.range');
        Route::resource('holidays', HolidayController::class)->except(['create', 'show', 'edit']);

        Route::post('kiosk-devices/{kiosk_device}/regenerate-token', [KioskDeviceController::class, 'regenerateToken'])
            ->name('kiosk-devices.regenerate-token');
        Route::post('kiosk-devices/{kiosk_device}/revoke', [KioskDeviceController::class, 'revoke'])
            ->name('kiosk-devices.revoke');
        Route::resource('kiosk-devices', KioskDeviceController::class)->only(['index', 'store', 'destroy']);

        Route::get('parents', [ParentController::class, 'index'])->name('parents.index');
        Route::post('parents/{parent}/reset-pin', [ParentController::class, 'resetPin'])->name('parents.reset-pin');
        Route::post('students/{student}/activation-code', [ParentController::class, 'issueActivationCode'])
            ->name('students.activation-code');
        Route::get('classrooms/{classroom}/activation-codes/export', [ParentController::class, 'exportClassroomCodes'])
            ->name('classrooms.activation-codes.export');

        Route::get('settings', [SchoolSettingController::class, 'index'])->name('settings.index');
        Route::put('settings', [SchoolSettingController::class, 'update'])->name('settings.update');
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });
