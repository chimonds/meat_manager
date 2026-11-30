<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware(['auth', EnsureActiveUser::class])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // The Butchery log app (the same single page as before).
    Route::get('/', fn (Request $r) => view('app', ['user' => $r->user()]))->name('home');

    Route::prefix('api')->group(base_path('routes/data.php'));
});
