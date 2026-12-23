<?php

namespace App\Modules\Inventory\Recipe\Services;

use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Support\Money;

/**
 * Menghitung HPP per unit produk = Σ(qty bahan × last_cost) dibulatkan half-up (FR-REC-003).
 */
final class RecipeCostCalculator
{
    public function calculateForRecipe(?Recipe $recipe): int
    {
        if ($recipe === null) {
            return 0;
        }

        $total = '0.00000000';

        foreach ($recipe->items as $item) {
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

        return Money::halfUp($total);
    }
}
