<?php

/*
 * API for the Android app, served under /api/v1 (see bootstrap/app.php).
 * Sign in with POST /auth/login to get a token, then send it as "Authorization: Bearer <token>".
 */

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChecklistController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeliveryController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\SlaughterController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\TranslationController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login'])->name('api.v1.login');
// Name, description and logo for the sign-in screen: public.
Route::get('brand', [BrandingController::class, 'show'])->name('api.v1.brand');
// Translations changed by an administrator, laid over the app's own copy: public, like the text.
Route::get('translations/{locale}', [TranslationController::class, 'overrides'])->name('api.v1.translations');

Route::middleware(['auth:sanctum', EnsureActiveUser::class])->group(function () {
    Route::name('api.v1.')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me'])->name('me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('lookups', LookupController::class)->name('lookups');
        // The home screen's figures for one working date.
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
        Route::post('deliveries', [DeliveryController::class, 'store'])->name('deliveries.store');
        Route::put('deliveries/{id}', [DeliveryController::class, 'update'])->name('deliveries.update');

        Route::get('slaughters', [SlaughterController::class, 'index'])->name('slaughters.index');
        Route::get('slaughters/animals', [SlaughterController::class, 'animals'])->name('slaughters.animals');
        Route::post('slaughters', [SlaughterController::class, 'store'])->name('slaughters.store');

        Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
        Route::post('sales', [SaleController::class, 'store'])->name('sales.store');
        Route::get('sales/live-animals', [SaleController::class, 'liveAnimals'])->name('sales.live-animals');

        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');

        Route::get('customers/{id}', [CustomerController::class, 'show'])->name('customers.show');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');

        Route::get('checklist', [ChecklistController::class, 'index'])->name('checklist.index');
        Route::put('checklist/{date}/{item}', [ChecklistController::class, 'tick'])->name('checklist.tick');
        Route::delete('checklist/{date}/{item}', [ChecklistController::class, 'untick'])->name('checklist.untick');

        // Slaughter fees owed to providers; paying and undoing use the shared fees/pay routes.
        Route::get('fees', [FeeController::class, 'summary'])->name('fees.index');
    });

    // The same generic record API the web page uses, for screens not built natively yet.
    Route::group([], base_path('routes/data.php'));
});
