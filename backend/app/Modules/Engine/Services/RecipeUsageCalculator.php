<?php

namespace App\Modules\Engine\Services;

use App\Modules\Engine\Data\IngredientUsage;
use App\Modules\Engine\Data\OrderItemUsageInput;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use App\Modules\Platform\Tenant\TenantContext;
use App\Modules\Platform\Tenant\TenantQuery;
use App\Support\Quantity;

/**
 * Menghitung agregat kebutuhan bahan baku per order berdasarkan snapshot recipe_id (FR-ENG-001, BR-009, BR-010).
 */
final class RecipeUsageCalculator
{
    /**
     * Hitung total kebutuhan bahan per order berdasarkan order_items yang tersimpan di database.
     *
     * @return list<IngredientUsage> Terurut menaik berdasarkan ingredient_id (ADR-002).
     */
    public function calculateForOrderId(int $orderId, ?int $businessId = null): array
    {
        if ($businessId !== null) {
            return app(TenantContext::class)->runAs(
                $businessId,
                fn (): array => $this->calculateForOrderIdInActiveTenant($orderId),
            );
        }

        return $this->calculateForOrderIdInActiveTenant($orderId);
    }

    /**
     * Hitung agregat kebutuhan bahan dari daftar item order × versi recipe snapshot.
     * Produk tanpa recipe (recipeId === null) dilewati (BR-010).
     *
     * @param  iterable<int, OrderItemUsageInput>  $items
     * @return list<IngredientUsage> Terurut menaik berdasarkan ingredient_id (ADR-002).
     */
    public function calculate(iterable $items): array
    {
        $validItems = [];
        $recipeIds = [];

        foreach ($items as $item) {
            if ($item->recipeId === null || $item->quantity <= 0) {
                continue;
            }

            $validItems[] = $item;
            $recipeIds[$item->recipeId] = true;
        }

        if ($validItems === []) {
            return [];
        }

        /** @var array<int, list<RecipeItem>> $recipeItemsByRecipe */
        $recipeItemsByRecipe = RecipeItem::query()
            ->whereIn('recipe_id', array_keys($recipeIds))
            ->get(['recipe_id', 'ingredient_id', 'quantity'])
            ->groupBy('recipe_id')
            ->map(fn ($group): array => $group->values()->all())
            ->all();

        /** @var array<int, Quantity> $totals */
        $totals = [];

        foreach ($validItems as $item) {
            /** @var int $recipeId */
            $recipeId = $item->recipeId;
            $recipeItems = $recipeItemsByRecipe[$recipeId] ?? [];

            foreach ($recipeItems as $recipeItem) {
                $ingredientId = (int) $recipeItem->ingredient_id;
                $lineUsage = Quantity::of((string) $recipeItem->quantity)->multiplyInt($item->quantity);

                if ($lineUsage->isZero()) {
                    continue;
                }

                $totals[$ingredientId] = isset($totals[$ingredientId])
                    ? $totals[$ingredientId]->add($lineUsage)
                    : $lineUsage;
            }
        }

        ksort($totals, SORT_NUMERIC);

        $usages = [];
        foreach ($totals as $ingredientId => $quantity) {
            $usages[] = new IngredientUsage(
                ingredientId: $ingredientId,
                quantity: $quantity,
            );
        }

        return $usages;
    }

    /**
     * @return list<IngredientUsage>
     */
    private function calculateForOrderIdInActiveTenant(int $orderId): array
    {
        $rows = TenantQuery::table('order_items')
            ->where('order_id', $orderId)
            ->get(['product_id', 'recipe_id', 'quantity']);

        if ($rows->isEmpty()) {
            return [];
        }

        $inputs = [];
        foreach ($rows as $row) {
            $inputs[] = new OrderItemUsageInput(
                recipeId: $row->recipe_id !== null ? (int) $row->recipe_id : null,
                quantity: (int) $row->quantity,
                productId: $row->product_id !== null ? (int) $row->product_id : null,
            );
        }

        return $this->calculate($inputs);
    }
}
