<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\SemesterController;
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
    });
