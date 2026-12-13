<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        $zone = config('scanning.timezone');
        config(['app.timezone' => $zone]);
        date_default_timezone_set($zone);
    }
}
