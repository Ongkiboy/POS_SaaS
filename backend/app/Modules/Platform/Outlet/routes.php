<?php

use App\Modules\Platform\Outlet\Http\Controllers\OutletController;
use App\Modules\Platform\Outlet\Http\Controllers\OutletSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/outlets', [OutletController::class, 'index'])
        ->middleware('permission:outlets.view')->name('platform.outlets.index');
    Route::post('/outlets', [OutletController::class, 'store'])
        ->middleware('permission:outlets.manage')->name('platform.outlets.store');
    Route::put('/outlets/{outlet}', [OutletController::class, 'update'])
        ->middleware('permission:outlets.manage')->name('platform.outlets.update');
    Route::get('/outlets/{outlet}/settings', [OutletSettingsController::class, 'show'])
        ->middleware('permission:settings.view')->name('platform.outlets.settings.show');
    Route::put('/outlets/{outlet}/settings', [OutletSettingsController::class, 'update'])
        ->middleware('permission:settings.update')->name('platform.outlets.settings.update');
});
