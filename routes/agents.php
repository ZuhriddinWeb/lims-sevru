<?php

/*
| [Paket 50] Kiosk va yo'nalishlar. Hammasi portal/* ostida — agent va buyurtmachi mas'uli portal devori
| (CustomerPortalFence) ichida ishlaydi; laboratoriya xodimiga ham ochiq (huquq controller ichida tekshiriladi).
| AgentsServiceProvider /api prefiksi bilan yuklaydi.
*/

use App\Http\Controllers\Api\Agents\AgentRoutesController;
use App\Http\Controllers\Api\Agents\KioskController;
use Illuminate\Support\Facades\Route;

// Kioskka kirish: tabel + PIN (sessiya ochiladi). Sekundiga ko'p urinishdan himoya + tabel bo'yicha 5 urinish / 5 daqiqa
Route::middleware(['throttle:20,1'])->post('/portal/kiosk/login', [KioskController::class, 'login']);

Route::middleware('auth:sanctum')->prefix('portal')->group(function () {
    Route::get('/kiosk', [KioskController::class, 'show']);
    Route::post('/kiosk/submit', [KioskController::class, 'submit'])->middleware('throttle:30,1');
    Route::get('/kiosk/photo', [KioskController::class, 'photo']);

    Route::prefix('agent-routes')->group(function () {
        Route::get('/context', [AgentRoutesController::class, 'context']);
        Route::get('/departments/{department}', [AgentRoutesController::class, 'show'])->whereNumber('department');
        Route::post('/routes', [AgentRoutesController::class, 'storeRoute']);
        Route::put('/routes/{departmentRoute}', [AgentRoutesController::class, 'updateRoute'])->whereNumber('departmentRoute');
        Route::delete('/routes/{departmentRoute}', [AgentRoutesController::class, 'destroyRoute'])->whereNumber('departmentRoute');
        Route::post('/copy-routes', [AgentRoutesController::class, 'copyRoutes']);
        Route::put('/agents/{user}/limits', [AgentRoutesController::class, 'setLimits'])->whereNumber('user');
        Route::post('/agents/{user}/copy-limits', [AgentRoutesController::class, 'copyLimits'])->whereNumber('user');
        Route::post('/substitutes', [AgentRoutesController::class, 'storeSubstitute']);
        Route::delete('/substitutes/{id}', [AgentRoutesController::class, 'destroySubstitute'])->whereNumber('id');
    });
});
