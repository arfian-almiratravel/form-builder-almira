<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Http\Middleware\NoStoreResponse;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::middleware(['throttle:30,1', NoStoreResponse::class])
        ->prefix('settings/two-factor')
        ->name('settings.two-factor.')
        ->group(function () {
            Route::post('setup', [TwoFactorController::class, 'setup'])->name('setup');
            Route::post('confirm', [TwoFactorController::class, 'confirm'])->name('confirm');
            Route::delete('pending', [TwoFactorController::class, 'cancelPending'])->name('pending.destroy');
            Route::post('email-code', [TwoFactorController::class, 'sendEmailCode'])->name('email-code');
            Route::post('disable', [TwoFactorController::class, 'disable'])->name('disable');
            Route::post('recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('recovery-codes');
        });
});
