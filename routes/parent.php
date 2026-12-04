<?php

use App\Http\Controllers\Parent\MyChildrenController;
use App\Http\Controllers\Parent\ParentAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('parent-activate', [ParentAuthController::class, 'showActivate'])->name('parent.activate');
    Route::post('parent-activate', [ParentAuthController::class, 'activate'])
        ->middleware('throttle:parent-activate')
        ->name('parent.activate.store');

    Route::get('parent-login', [ParentAuthController::class, 'showLogin'])->name('parent.login');
    Route::post('parent-login', [ParentAuthController::class, 'login'])
        ->middleware('throttle:parent-login')
        ->name('parent.login.store');
});

Route::middleware(['auth', 'role:parent'])
    ->prefix('my-children')
    ->name('parent.children.')
    ->group(function (): void {
        Route::get('/', [MyChildrenController::class, 'index'])->name('index');
        Route::get('/link', [MyChildrenController::class, 'showLink'])->name('link');
        Route::post('/link', [MyChildrenController::class, 'link'])
            ->middleware('throttle:parent-activate')
            ->name('link.store');
        Route::post('/{student}/pickup', [MyChildrenController::class, 'requestPickup'])
            ->name('pickup');
    });
