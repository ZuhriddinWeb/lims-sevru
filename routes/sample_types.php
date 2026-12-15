<?php

/*
| [Paket 48] Namuna turlari va holatlari; sinov profillariga tur belgilash.
| SampleTypesServiceProvider /api prefiksi bilan yuklaydi.
*/

use App\Http\Controllers\Api\SampleStateController;
use App\Http\Controllers\Api\SampleTypeController;
use App\Http\Controllers\Api\TestProfileTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/sample-types', [SampleTypeController::class, 'index']);
    Route::post('/sample-types', [SampleTypeController::class, 'store'])->middleware('permission:catalog.manage');
    Route::put('/sample-types/{sampleType}', [SampleTypeController::class, 'update'])->middleware('permission:catalog.manage');
    Route::delete('/sample-types/{sampleType}', [SampleTypeController::class, 'destroy'])->middleware('permission:catalog.manage');

    Route::get('/sample-states', [SampleStateController::class, 'index']);
    Route::post('/sample-states', [SampleStateController::class, 'store'])->middleware('permission:catalog.manage');
    Route::put('/sample-states/{sampleState}', [SampleStateController::class, 'update'])->middleware('permission:catalog.manage');
    Route::delete('/sample-states/{sampleState}', [SampleStateController::class, 'destroy'])->middleware('permission:catalog.manage');

    // Mavjud profillarga turni nomidan taklif qilish va tasdiqlash
    Route::get('/test-profiles/type-suggestions', [TestProfileTypeController::class, 'suggestions'])->middleware('permission:catalog.manage');
    Route::post('/test-profiles/assign-types', [TestProfileTypeController::class, 'assign'])->middleware('permission:catalog.manage');
});
