<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AdminCityController;
use App\Http\Controllers\Api\V1\AdminCuisineController;
use App\Http\Controllers\Api\V1\AdminDishCategoryController;
use App\Http\Controllers\Api\V1\AdminKitchenController;
use App\Http\Controllers\Api\V1\AdminPaymentMethodController;
use App\Http\Controllers\Api\V1\AdminRoleController;
use App\Http\Controllers\Api\V1\AdminTopupController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CityController;
use App\Http\Controllers\Api\V1\CuisineController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DishCategoryController;
use App\Http\Controllers\Api\V1\DishController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\KitchenController;
use App\Http\Controllers\Api\V1\KitchenCuisineController;
use App\Http\Controllers\Api\V1\KitchenTopupController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentMethodController;
use App\Http\Controllers\Api\V1\PhoneController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/otp', [AuthController::class, 'otp'])->name('auth.otp');
    Route::post('auth/verify', [AuthController::class, 'verify'])->name('auth.verify');
    Route::get('cities', [CityController::class, 'index'])->name('cities.index');
    Route::get('dish-categories', [DishCategoryController::class, 'index'])->name('dish-categories.index');
    Route::get('cuisines', [CuisineController::class, 'index'])->name('cuisines.index');
    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('kitchens', [KitchenController::class, 'catalog'])->name('kitchens.index');
        Route::get('kitchens/{publicId}/dishes', [DishController::class, 'kitchen'])->name('kitchens.dishes.index');
        Route::get('kitchens/{publicId}', [KitchenController::class, 'catalogShow'])->name('kitchens.show');
        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::patch('me', [MeController::class, 'update'])->name('me.update');
        Route::delete('me', [MeController::class, 'destroy'])->name('me.destroy');
        Route::post('me/phone/current', [PhoneController::class, 'sendCurrent'])->name('me.phone.current');
        Route::post('me/phone/current/verify', [PhoneController::class, 'verifyCurrent'])->name('me.phone.current.verify');
        Route::post('me/phone', [PhoneController::class, 'sendNew'])->name('me.phone');
        Route::post('me/phone/verify', [PhoneController::class, 'verifyNew'])->name('me.phone.verify');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::post('me/devices', [DeviceController::class, 'store'])->name('me.devices.store');
        Route::get('me/notifications', [NotificationController::class, 'index'])->name('me.notifications.index');
        Route::post('me/notifications/{publicId}/read', [NotificationController::class, 'read'])->name('me.notifications.read');
        Route::get('me/kitchen', [KitchenController::class, 'show'])->name('me.kitchen.show');
        Route::patch('me/kitchen', [KitchenController::class, 'update'])->name('me.kitchen.update');
        Route::post('kitchens', [KitchenController::class, 'store'])->name('kitchens.store');
        Route::get('me/addresses', [AddressController::class, 'index'])->name('me.addresses.index');
        Route::post('me/addresses', [AddressController::class, 'store'])->name('me.addresses.store');
        Route::patch('me/addresses/{publicId}', [AddressController::class, 'update'])->name('me.addresses.update');
        Route::delete('me/addresses/{publicId}', [AddressController::class, 'destroy'])->name('me.addresses.destroy');
        Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('me/orders', [OrderController::class, 'index'])->name('me.orders.index');
        Route::get('me/orders/{publicId}', [OrderController::class, 'show'])->name('me.orders.show');
        Route::post('me/orders/{publicId}/cancel', [OrderController::class, 'cancel'])->name('me.orders.cancel');

        Route::middleware('role:cook')->group(function (): void {
            Route::get('me/dishes', [DishController::class, 'index'])->name('me.dishes.index');
            Route::post('me/dishes', [DishController::class, 'store'])->name('me.dishes.store');
            Route::patch('me/dishes/{publicId}', [DishController::class, 'update'])->name('me.dishes.update');
            Route::delete('me/dishes/{publicId}', [DishController::class, 'destroy'])->name('me.dishes.destroy');
            Route::put('me/kitchen/cuisines', [KitchenCuisineController::class, 'update'])->name('me.kitchen.cuisines.update');
            Route::patch('me/kitchen/photos', [KitchenController::class, 'photos'])->name('me.kitchen.photos.update');
            Route::patch('me/kitchen/open', [KitchenController::class, 'open'])->name('me.kitchen.open');
            Route::patch('me/kitchen/delivery', [KitchenController::class, 'delivery'])->name('me.kitchen.delivery');
            Route::get('me/kitchen/wallet', [KitchenController::class, 'wallet'])->name('me.kitchen.wallet');
            Route::get('me/kitchen/payment-methods', [PaymentMethodController::class, 'index'])->name('me.kitchen.payment-methods.index');
            Route::get('me/kitchen/topups', [KitchenTopupController::class, 'index'])->name('me.kitchen.topups.index');
            Route::post('me/kitchen/topups', [KitchenTopupController::class, 'store'])->name('me.kitchen.topups.store');
            Route::get('me/kitchen/topups/{publicId}', [KitchenTopupController::class, 'show'])->name('me.kitchen.topups.show');
            Route::get('me/kitchen/orders', [OrderController::class, 'kitchen'])->name('me.kitchen.orders.index');
            Route::post('me/kitchen/orders/{publicId}/accept', [OrderController::class, 'accept'])->name('me.kitchen.orders.accept');
            Route::post('me/kitchen/orders/{publicId}/reject', [OrderController::class, 'reject'])->name('me.kitchen.orders.reject');
            Route::post('me/kitchen/orders/{publicId}/status', [OrderController::class, 'advance'])->name('me.kitchen.orders.advance');
        });

        Route::middleware('role:driver')->group(function (): void {
            Route::get('me/driver', [DriverController::class, 'show'])->name('me.driver.show');
            Route::post('me/driver', [DriverController::class, 'store'])->name('me.driver.store');
            Route::patch('me/driver', [DriverController::class, 'update'])->name('me.driver.update');
            Route::get('driver/orders', [DriverController::class, 'orders'])->name('driver.orders.index');
            Route::post('driver/orders/{publicId}/claim', [DriverController::class, 'claim'])->name('driver.orders.claim');
            Route::post('driver/orders/{publicId}/pickup', [DriverController::class, 'pickup'])->name('driver.orders.pickup');
            Route::post('driver/orders/{publicId}/deliver', [DriverController::class, 'deliver'])->name('driver.orders.deliver');
        });

        Route::middleware('role:admin')->prefix('admin')->group(function (): void {
            Route::post('users/{publicId}/roles', [AdminRoleController::class, 'store'])->name('admin.roles.store');
            Route::delete('users/{publicId}/roles/{role}', [AdminRoleController::class, 'destroy'])->name('admin.roles.destroy');
            Route::get('kitchens', [AdminKitchenController::class, 'index'])->name('admin.kitchens.index');
            Route::post('kitchens/{publicId}/approve', [AdminKitchenController::class, 'approve'])->name('admin.kitchens.approve');
            Route::post('kitchens/{publicId}/reject', [AdminKitchenController::class, 'reject'])->name('admin.kitchens.reject');
            Route::post('kitchens/{publicId}/topups', [AdminKitchenController::class, 'topup'])->name('admin.kitchens.topups.store');
            Route::get('payment-methods', [AdminPaymentMethodController::class, 'index'])->name('admin.payment-methods.index');
            Route::post('payment-methods', [AdminPaymentMethodController::class, 'store'])->name('admin.payment-methods.store');
            Route::patch('payment-methods/{publicId}', [AdminPaymentMethodController::class, 'update'])->name('admin.payment-methods.update');
            Route::get('topups', [AdminTopupController::class, 'index'])->name('admin.topups.index');
            Route::post('topups/{publicId}/confirm', [AdminTopupController::class, 'confirm'])->name('admin.topups.confirm');
            Route::post('topups/{publicId}/reject', [AdminTopupController::class, 'reject'])->name('admin.topups.reject');
            Route::get('cities', [AdminCityController::class, 'index'])->name('admin.cities.index');
            Route::post('cities', [AdminCityController::class, 'store'])->name('admin.cities.store');
            Route::patch('cities/{publicId}', [AdminCityController::class, 'update'])->name('admin.cities.update');
            Route::get('cities/{publicId}/fee-tiers', [AdminCityController::class, 'tiers'])->name('admin.cities.fee-tiers.index');
            Route::post('cities/{publicId}/fee-tiers', [AdminCityController::class, 'storeTier'])->name('admin.cities.fee-tiers.store');
            Route::patch('fee-tiers/{publicId}', [AdminCityController::class, 'updateTier'])->name('admin.fee-tiers.update');
            Route::post('dish-categories', [AdminDishCategoryController::class, 'store'])->name('admin.dish-categories.store');
            Route::patch('dish-categories/{publicId}', [AdminDishCategoryController::class, 'update'])->name('admin.dish-categories.update');
            Route::post('cuisines', [AdminCuisineController::class, 'store'])->name('admin.cuisines.store');
            Route::patch('cuisines/{publicId}', [AdminCuisineController::class, 'update'])->name('admin.cuisines.update');
        });
    });
});
