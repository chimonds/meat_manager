<?php

/*
 * The generic record API, shared by the web page (/api, session sign-in)
 * and the Android app (/api/v1, token sign-in).
 */

use App\Http\Controllers\DbController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('db', [DbController::class, 'versions']);
Route::get('db/{col}', [DbController::class, 'index']);
Route::post('db/{col}', [DbController::class, 'store']);
Route::get('db/{col}/{id}', [DbController::class, 'show']);
Route::put('db/{col}/{id}', [DbController::class, 'put']);
Route::patch('db/{col}/{id}', [DbController::class, 'patch']);
Route::delete('db/{col}/{id}', [DbController::class, 'destroy']);
Route::post('db/{col}/{id}/acquire', [DbController::class, 'acquire']);

Route::put('me/locale', [UserController::class, 'locale']);

Route::post('fees/pay', [FeeController::class, 'pay']);
Route::delete('fees/payments/{id}', [FeeController::class, 'undo']);

Route::post('users/profiles', [UserController::class, 'profiles']);
Route::get('users/search', [UserController::class, 'search']);
Route::get('users', [UserController::class, 'accounts']);
Route::post('users', [UserController::class, 'create']);
Route::post('users/{user}/password', [UserController::class, 'password']);
Route::post('users/{user}/active', [UserController::class, 'active']);
