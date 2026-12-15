<?php

namespace App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * [Paket 51] Nazorat rejalari va smena navbati. SampleIntakeServiceProvider o'zi ro'yxatdan o'tkazadi —
 * bootstrap/providers.php ga qator SHART EMAS.
 */
class ControlServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(\App\Services\Control\ControlPlans::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/control.php'));
        }
        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Console\Commands\ControlGenerate::class,
                \App\Console\Commands\ControlPlanImport::class,
            ]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('control:generate')->everyTenMinutes()->withoutOverlapping(15);
        });
    }
}
