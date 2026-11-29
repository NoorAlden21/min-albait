<?php

use App\Http\Controllers\Api\V1\AdminRoleController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PhoneController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/otp', [AuthController::class, 'otp'])->name('auth.otp');
    Route::post('auth/verify', [AuthController::class, 'verify'])->name('auth.verify');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::patch('me', [MeController::class, 'update'])->name('me.update');
        Route::delete('me', [MeController::class, 'destroy'])->name('me.destroy');
        Route::post('me/phone/current', [PhoneController::class, 'sendCurrent'])->name('me.phone.current');
        Route::post('me/phone/current/verify', [PhoneController::class, 'verifyCurrent'])->name('me.phone.current.verify');
        Route::post('me/phone', [PhoneController::class, 'sendNew'])->name('me.phone');
        Route::post('me/phone/verify', [PhoneController::class, 'verifyNew'])->name('me.phone.verify');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');

        Route::middleware('role:admin')->prefix('admin')->group(function (): void {
            Route::post('users/{publicId}/roles', [AdminRoleController::class, 'store'])->name('admin.roles.store');
            Route::delete('users/{publicId}/roles/{role}', [AdminRoleController::class, 'destroy'])->name('admin.roles.destroy');
        });
    });
});
