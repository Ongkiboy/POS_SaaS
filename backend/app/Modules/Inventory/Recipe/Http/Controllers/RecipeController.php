<?php

namespace App\Modules\Inventory\Recipe\Http\Controllers;

use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Inventory\Recipe\Actions\SaveProductRecipe;
use App\Modules\Inventory\Recipe\Http\Requests\UpsertRecipeRequest;
use App\Modules\Inventory\Recipe\Http\Resources\RecipeResource;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Modules\Inventory\Recipe\Services\RecipeCostCalculator;
use App\Modules\Platform\User\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

final class RecipeController
{
    public function __construct(
        private readonly RecipeCostCalculator $costCalculator,
    ) {}

    public function show(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new LogicException('User belum terautentikasi.');
        }

        /** @var Recipe|null $recipe */
        $recipe = Recipe::query()
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->with(['items.ingredient.baseUnit'])
            ->first();

        $includeHpp = $this->canViewHpp($user);
        $hpp = $includeHpp ? $this->costCalculator->calculateForRecipe($recipe) : 0;

        return ApiResponse::success(
            (new RecipeResource($product, $recipe, $includeHpp, $hpp))->resolve($request),
            'Recipe produk',
        );
    }

    public function upsert(
        UpsertRecipeRequest $request,
        Product $product,
        SaveProductRecipe $saveRecipe,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new LogicException('User belum terautentikasi.');
        }

        /** @var list<array{ingredient_id: int|string, quantity: int|string|float}> $items */
        $items = $request->validated('items');

        $recipe = $saveRecipe->handle(
            product: $product,
            items: $items,
            userId: (int) $user->id,
        );

        $includeHpp = $this->canViewHpp($user);
        $hpp = $includeHpp ? $this->costCalculator->calculateForRecipe($recipe) : 0;

        return ApiResponse::success(
            (new RecipeResource($product, $recipe, $includeHpp, $hpp))->resolve($request),
            'Recipe berhasil disimpan',
        );
    }

    private function canViewHpp(User $user): bool
    {
        // FR-REC-003: HPP hanya tampil untuk Owner dan Manager.
        return $user->hasAnyRole(['OWNER', 'MANAGER']) && $user->can('recipes.manage');
    }
}
