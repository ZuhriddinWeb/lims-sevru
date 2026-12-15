<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * [Paket 50] Kiosk, yo'nalishlar va agentlar. SampleIntakeServiceProvider o'zi ro'yxatdan o'tkazadi —
 * bootstrap/providers.php ga qator SHART EMAS.
 */
class AgentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(\App\Services\Agents\AgentRoutes::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/agents.php'));
        }
    }
}
