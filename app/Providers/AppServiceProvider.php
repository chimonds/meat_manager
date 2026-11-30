<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Collection names and record ids as the Butchery log screens use them.
        Route::pattern('col', '[A-Za-z]+');
        Route::pattern('id', '[A-Za-z0-9_\-.~:@+]{1,40}');
        Route::pattern('user', '[0-9]+');
    }
}
