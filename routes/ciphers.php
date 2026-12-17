<?php

/*
| [Paket 53] Shifrlar va yorliqlar. CiphersServiceProvider /api prefiksi bilan yuklaydi.
*/

use App\Http\Controllers\Api\Ciphers\CipherController;
use App\Http\Controllers\Api\Ciphers\CipherModeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('ciphers')->group(function () {
    Route::middleware('permission:ciphers.print|ciphers.manage')->group(function () {
        Route::get('/context', [CipherController::class, 'context']);
        Route::get('/batches', [CipherController::class, 'batches']);
        Route::post('/batches', [CipherController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/batches/{batch}', [CipherController::class, 'show'])->whereNumber('batch');
        Route::post('/batches/{batch}/printed', [CipherController::class, 'printed'])->whereNumber('batch');
        Route::post('/void', [CipherController::class, 'void']);
    });
    Route::get('/lookup', [CipherController::class, 'lookup'])->middleware('permission:ciphers.print|samples.view');
    Route::get('/labels/samples', [CipherController::class, 'sampleLabels'])->middleware('permission:ciphers.print|samples.view');
    Route::put('/settings', [CipherController::class, 'settings'])->middleware('permission:ciphers.manage');
});

/* [Paket 54] Shifr berish rejimlari: laboratoriya sozlamasi va bo'lim sahifasi (portal devori ichida — /api/portal/*) */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/ciphers/modes', [CipherModeController::class, 'modes'])->middleware('permission:ciphers.print|ciphers.manage');
    Route::put('/ciphers/modes', [CipherModeController::class, 'saveModes'])->middleware('permission:ciphers.manage');
    Route::post('/ciphers/prepare', [CipherModeController::class, 'prepare'])->middleware(['permission:ciphers.manage', 'throttle:10,1']);

    Route::get('/portal/ciphers', [CipherModeController::class, 'day']);
    Route::get('/portal/ciphers/labels', [CipherModeController::class, 'labels']);
    Route::post('/portal/ciphers/printed', [CipherModeController::class, 'printed']);
});
