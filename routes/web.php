<?php

use App\Http\Controllers\Api\V1\DeliveryController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\MpesaController;
use App\Http\Controllers\TranslationController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The logo is public: the sign-in page shows it.
Route::get('/brand/logo', [BrandingController::class, 'logo'])->name('brand.logo');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware(['auth', EnsureActiveUser::class])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // The Butchery log app (the same single page as before).
    Route::get('/', fn (Request $r) => view('app', ['user' => $r->user()]))->name('home');

    Route::prefix('api')->group(base_path('routes/data.php'));

    // Editing a delivery on the Receiving page, with the same rules as the Android app.
    Route::put('/api/deliveries/{id}', [DeliveryController::class, 'update'])->name('deliveries.edit');

    // Name, description and logo: changed on the web Settings page only.
    Route::post('/api/branding', [BrandingController::class, 'update'])->name('branding.update');

    // M-Pesa page: transactions uploaded from M-Pesa statements (web only).
    Route::get('/api/mpesa', [MpesaController::class, 'index'])->name('mpesa.index');
    Route::get('/api/mpesa/insights', [MpesaController::class, 'insights'])->name('mpesa.insights');
    Route::get('/api/mpesa/daily', [MpesaController::class, 'daily'])->name('mpesa.daily');
    Route::post('/api/mpesa/upload', [MpesaController::class, 'upload'])->name('mpesa.upload');

    // Translations page (administrators, web only).
    Route::get('/api/translations/{locale}', [TranslationController::class, 'index'])->name('translations.index');
    Route::put('/api/translations/{locale}', [TranslationController::class, 'update'])->name('translations.update');
    Route::post('/api/translations/{locale}/reset', [TranslationController::class, 'reset'])->name('translations.reset');
});
