<?php

use App\Modules\Inventory\Recipe\Http\Controllers\RecipeController;
use Illuminate\Support\Facades\Route;

// Prefix /api/v1 dan middleware 'api' sudah dipasang ModuleServiceProvider.
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/products/{product}/recipe', [RecipeController::class, 'show'])
        ->middleware('permission:recipes.view')
        ->name('inventory.recipes.show');

    Route::put('/products/{product}/recipe', [RecipeController::class, 'upsert'])
        ->middleware('permission:recipes.manage')
        ->name('inventory.recipes.upsert');
});
