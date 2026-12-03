<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'two_factor.admin'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
require __DIR__.'/homeroom.php';
require __DIR__.'/teacher.php';
require __DIR__.'/picket.php';
require __DIR__.'/counseling.php';
require __DIR__.'/reports.php';
require __DIR__.'/kiosk.php';
require __DIR__.'/parent.php';
