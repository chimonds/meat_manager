<?php

namespace App\Providers;

use App\Support\Branding;
use App\Support\OverridingTranslationLoader;
use App\Support\Translations;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Server messages use the translations an administrator changed (Translations page).
        $this->app->extend('translation.loader', fn ($loader, $app) => new OverridingTranslationLoader($loader, $app->make(Translations::class)));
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
        Route::pattern('locale', '[a-z]{2,10}');

        // On Windows, `php artisan serve` starts PHP without TEMP and TMP, so PHP has nowhere to
        // put uploaded files (M-Pesa statements, the logo) and drops them. Pass them on.
        ServeCommand::$passthroughVariables = array_values(array_unique([...ServeCommand::$passthroughVariables, 'TEMP', 'TMP']));

        // Name, description and logo for the page and its sign-in page.
        View::composer(['app', 'login'], fn ($view) => $view->with('brand', app(Branding::class)->current()));
    }
}
