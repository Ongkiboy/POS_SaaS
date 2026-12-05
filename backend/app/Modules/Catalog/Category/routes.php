<?php

use App\Modules\Catalog\Category\Http\Controllers\CategoryController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware('permission:products.view')->name('catalog.categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])
        ->middleware('permission:products.create')->name('catalog.categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])
        ->middleware('permission:products.update')->name('catalog.categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('permission:products.delete')->name('catalog.categories.destroy');
});
