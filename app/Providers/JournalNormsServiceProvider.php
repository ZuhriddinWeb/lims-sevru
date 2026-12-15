<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * [Paket 52] Jurnal raqami, profil me'yorlari, sozlama importi. SampleIntakeServiceProvider o'zi ro'yxatdan
 * o'tkazadi — bootstrap/providers.php ga qator SHART EMAS.
 */
class JournalNormsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/norms.php'));
        }
        if ($this->app->runningInConsole()) {
            $this->commands([\App\Console\Commands\SettingsImport::class]);
        }
    }
}
