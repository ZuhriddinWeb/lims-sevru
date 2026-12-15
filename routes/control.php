<?php

/*
| [Paket 51] Nazorat rejalari (rejali oqim) va «Smena navbati». ControlServiceProvider /api prefiksi bilan yuklaydi.
*/

use App\Http\Controllers\Api\Control\ControlBoardController;
use App\Http\Controllers\Api\Control\ControlPlanController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('permission:control_plans.manage')->prefix('control-plans')->group(function () {
        Route::get('/', [ControlPlanController::class, 'index']);
        Route::get('/options', [ControlPlanController::class, 'options']);
        Route::post('/', [ControlPlanController::class, 'store']);
        Route::get('/{controlPlan}', [ControlPlanController::class, 'show'])->whereNumber('controlPlan');
        Route::put('/{controlPlan}', [ControlPlanController::class, 'update'])->whereNumber('controlPlan');
        Route::delete('/{controlPlan}', [ControlPlanController::class, 'destroy'])->whereNumber('controlPlan');
    });

    Route::prefix('control-board')->group(function () {
        Route::get('/context', [ControlBoardController::class, 'context'])->middleware('permission:control_board.view|control_board.receive');
        Route::get('/{controlPlan}', [ControlBoardController::class, 'board'])->whereNumber('controlPlan')
            ->middleware('permission:control_board.view|control_board.receive');
        Route::post('/{controlPlan}/receive', [ControlBoardController::class, 'receive'])->whereNumber('controlPlan')
            ->middleware(['permission:control_board.receive', 'throttle:60,1']);
        Route::post('/{controlPlan}/skip', [ControlBoardController::class, 'skip'])->whereNumber('controlPlan')
            ->middleware('permission:control_board.receive');
        Route::post('/{controlPlan}/restore', [ControlBoardController::class, 'restore'])->whereNumber('controlPlan')
            ->middleware('permission:control_board.receive');
    });
});
