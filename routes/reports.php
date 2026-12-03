<?php

use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Reports\ReportExportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two_factor.admin'])
    ->prefix('reports')
    ->name('reports.')
    ->group(function (): void {
        Route::get('daily', [ReportController::class, 'daily'])->name('daily');
        Route::get('monthly', [ReportController::class, 'monthly'])->name('monthly');
        Route::get('late-history', [ReportController::class, 'lateHistory'])->name('late-history');
        Route::get('coaching', [ReportController::class, 'coaching'])->name('coaching');
        Route::post('export', [ReportExportController::class, 'store'])->name('export');
        Route::get('exports', [ReportExportController::class, 'index'])->name('exports.index');
        Route::get('exports/{reportExport}/download', [ReportExportController::class, 'download'])->name('exports.download');
    });
