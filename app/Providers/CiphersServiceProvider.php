<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * [Paket 53] Shifrlar, yorliqlar, maxfiy namunalar. SampleIntakeServiceProvider o'zi ro'yxatdan o'tkazadi —
 * bootstrap/providers.php ga qator SHART EMAS.
 */
class CiphersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(\App\Services\Ciphers\Ciphers::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/ciphers.php'));
        }
    }
}
