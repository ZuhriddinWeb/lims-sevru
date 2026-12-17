<?php

namespace App\Providers;

use Illuminate\Console\Scheduling\Schedule;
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
        $this->app->scoped(\App\Services\Ciphers\CipherModes::class); // [P54]
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/ciphers.php'));
        }
        // [P54] Shifr berish rejimlari: oldindan tayyorlash (jadval rejimi)
        if ($this->app->runningInConsole()) {
            $this->commands([\App\Console\Commands\CipherPrepare::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('lims:shifr-tayyorla')->hourlyAt(5)->withoutOverlapping(30);
        });
    }
}
