<?php

use App\Http\Controllers\Counseling\CounselingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two_factor.admin', 'role:counselor|admin'])
    ->prefix('counseling')
    ->name('counseling.')
    ->group(function (): void {
        Route::get('late-students', [CounselingController::class, 'lateStudents'])->name('late-students');
        Route::get('coachings', [CounselingController::class, 'coachings'])->name('coachings');
        Route::post('notes', [CounselingController::class, 'storeNote'])->name('notes.store');
    });
