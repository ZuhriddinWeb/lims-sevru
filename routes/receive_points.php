<?php

/*
| [Paket 49] Qabul nuqtalari, buyurtmani boshqa nuqtaga uzatish, foydalanuvchi fotosi.
| ReceivePointsServiceProvider /api prefiksi bilan yuklaydi.
*/

use App\Http\Controllers\Api\Intake\SampleRequestController;
use App\Http\Controllers\Api\ReceivePointController;
use App\Http\Controllers\Api\UserProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/receive-points', [ReceivePointController::class, 'index']);
    Route::post('/receive-points', [ReceivePointController::class, 'store'])->middleware('permission:catalog.manage');
    Route::put('/receive-points/{receivePoint}', [ReceivePointController::class, 'update'])->middleware('permission:catalog.manage');
    Route::delete('/receive-points/{receivePoint}', [ReceivePointController::class, 'destroy'])->middleware('permission:catalog.manage');

    Route::post('/sample-requests/{id}/move-point', [SampleRequestController::class, 'movePoint'])->whereNumber('id')
        ->middleware('permission:sample_requests.receive');

    // Foto: ko'rish — tizimga kirgan har kim (ism yonida); yuklash/o'chirish — foydalanuvchilarni tahrirlash huquqi
    Route::get('/users/{user}/photo', [UserProfileController::class, 'photo']);
    Route::post('/users/{user}/photo', [UserProfileController::class, 'uploadPhoto'])->middleware('permission:users.update');
    Route::delete('/users/{user}/photo', [UserProfileController::class, 'deletePhoto'])->middleware('permission:users.update');
});
