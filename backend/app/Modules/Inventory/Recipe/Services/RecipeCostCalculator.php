<?php

namespace App\Modules\Inventory\Recipe\Services;

use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Recipe\Data\RecipeHpp;
use App\Modules\Inventory\Recipe\Models\ModifierOptionRecipeItem;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use App\Support\Money;

/**
 * Kalkulator HPP per unit produk & modifier = Σ(qty bahan × last_cost) dibulatkan half-up (FR-REC-003).
 */
final class RecipeCostCalculator
{
    public function calculateForRecipe(?Recipe $recipe): int
    {
        return Money::halfUp($this->sumRecipeItems($recipe));
    }

    /**
     * Hitung total HPP modifier option terpilih (FR-REC-003).
     *
     * @param  list<int>  $modifierOptionIds
     */
    public function calculateForModifierOptions(array $modifierOptionIds, ?int $businessId = null): int
    {
        return Money::halfUp($this->sumModifierOptionItems($modifierOptionIds, $businessId));
    }

    /**
     * Hitung HPP unit produk (recipe aktif + modifier option terpilih) dan penanda no_recipe.
     * Produk tanpa recipe aktif memiliki HPP produk 0 dan noRecipe = true.
     *
     * @param  list<int>  $modifierOptionIds
     */
    public function calculateForProduct(Product $product, array $modifierOptionIds = []): RecipeHpp
    {
        /** @var Recipe|null $recipe */
        $recipe = Recipe::query()
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->with(['items.ingredient'])
            ->first();

        $productDecimal = $this->sumRecipeItems($recipe);
        $modifierDecimal = $this->sumModifierOptionItems($modifierOptionIds, (int) $product->business_id);

        /** @var numeric-string $productDecimal */
        /** @var numeric-string $modifierDecimal */
        $combinedDecimal = bcadd($productDecimal, $modifierDecimal, 8);

        $hasRecipe = $recipe !== null;

        return new RecipeHpp(
            hpp: Money::halfUp($combinedDecimal),
            productHpp: Money::halfUp($productDecimal),
            modifierHpp: Money::halfUp($modifierDecimal),
            hasRecipe: $hasRecipe,
            noRecipe: ! $hasRecipe,
            recipeId: $recipe?->id,
            recipeVersion: $recipe?->version,
        );
    }

    /**
     * @return numeric-string
     */
    private function sumRecipeItems(?Recipe $recipe): string
    {
        if ($recipe === null) {
            return '0.00000000';
        }

        $recipe->loadMissing(['items.ingredient']);

        return $this->sumItemsCost($recipe->items);
    }

    /**
     * @param  list<int>  $modifierOptionIds
     * @return numeric-string
     */
    private function sumModifierOptionItems(array $modifierOptionIds, ?int $businessId): string
    {
        $ids = array_values(array_unique(array_map('intval', $modifierOptionIds)));
        if ($ids === []) {
            return '0.00000000';
        }

        $query = ModifierOptionRecipeItem::query()
            ->whereIn('modifier_option_id', $ids)
            ->with('ingredient');

        if ($businessId !== null) {
            $query->where('business_id', $businessId);
        }

        return $this->sumItemsCost($query->get());
    }

    /**
     * @param  iterable<int, RecipeItem|ModifierOptionRecipeItem>  $items
     * @return numeric-string
     */
    private function sumItemsCost(iterable $items): string
    {
        $total = '0.00000000';

        foreach ($items as $item) {
            $ingredient = $item->ingredient;
            if (! $ingredient instanceof Ingredient) {
                continue;
            }

            /** @var numeric-string $quantity */
            $quantity = (string) $item->quantity;
            /** @var numeric-string $lastCost */
            $lastCost = (string) $ingredient->last_cost;

            $lineCost = bcmul($quantity, $lastCost, 8);
            $total = bcadd($total, $lineCost, 8);
        }

        return $total;
    }
}
