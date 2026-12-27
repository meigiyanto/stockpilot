<?php

namespace App\Providers;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
        // The public /up health endpoint must also fail when the database
        // is unreachable. The exception carries no connection details, so
        // nothing sensitive is exposed to unauthenticated callers.
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('SELECT 1');
        });
    }
}
