<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * [Paket 48] Namuna turlari va holatlari. SampleIntakeServiceProvider o'zi ro'yxatdan o'tkazadi —
 * bootstrap/providers.php ga qator SHART EMAS.
 */
class SampleTypesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/sample_types.php'));
        }
    }
}
