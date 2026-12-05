<?php

use App\Modules\Catalog\Product\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')->name('catalog.products.index');
    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create')->name('catalog.products.store');
    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view')->name('catalog.products.show');
    Route::put('/products/{product}', [ProductController::class, 'update'])
        ->middleware('permission:products.update')->name('catalog.products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.delete')->name('catalog.products.destroy');
});
