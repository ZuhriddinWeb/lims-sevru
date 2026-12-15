<?php

/*
| [Paket 52] Profil me'yorlari. JournalNormsServiceProvider /api prefiksi bilan yuklaydi.
*/

use App\Http\Controllers\Api\Norms\ProfileNormController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/test-profiles/{testProfile}/norms', [ProfileNormController::class, 'show'])->whereNumber('testProfile');
    Route::put('/test-profiles/{testProfile}/norms', [ProfileNormController::class, 'update'])->whereNumber('testProfile')
        ->middleware('permission:catalog.manage');
});
