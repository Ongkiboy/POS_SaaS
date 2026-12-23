<?php

namespace App\Modules\Inventory\Recipe\Actions;

use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use App\Modules\Platform\Audit\Services\AuditLogger;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan versi baru recipe produk dan menonaktifkan versi lama dalam satu transaksi (SEQ-REC-01, BR-013).
 */
final class SaveProductRecipe
{
    /**
     * @param  list<array{ingredient_id: int|string, quantity: int|string|float}>  $items
     */
    public function handle(Product $product, array $items, int $userId): Recipe
    {
        return DB::transaction(function () use ($product, $items, $userId): Recipe {
            // Kunci baris produk untuk serialisasi penulisan versi agar aman dari race condition.
            /** @var Product $lockedProduct */
            $lockedProduct = Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Recipe|null $previousRecipe */
            $previousRecipe = Recipe::query()
                ->where('product_id', $lockedProduct->id)
                ->where('is_active', true)
                ->with('items')
                ->first();

            $maxVersion = (int) (Recipe::query()
                ->where('product_id', $lockedProduct->id)
                ->max('version') ?? 0);

            $nextVersion = $maxVersion + 1;

            $beforeData = $previousRecipe !== null ? [
                'recipe_id' => $previousRecipe->id,
                'product_id' => $previousRecipe->product_id,
                'version' => $previousRecipe->version,
                'is_active' => true,
                'items' => $previousRecipe->items->map(fn (RecipeItem $item): array => [
                    'ingredient_id' => $item->ingredient_id,
                    'quantity' => (string) $item->quantity,
                ])->values()->all(),
            ] : null;

            Recipe::query()
                ->where('product_id', $lockedProduct->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            /** @var Recipe $newRecipe */
            $newRecipe = Recipe::query()->create([
                'business_id' => $lockedProduct->business_id,
                'product_id' => $lockedProduct->id,
                'version' => $nextVersion,
                'is_active' => true,
                'created_by' => $userId,
            ]);

            $afterItems = [];

            foreach ($items as $item) {
                $qtyString = Quantity::of((string) $item['quantity'])->toString();
                $ingredientId = (int) $item['ingredient_id'];

                RecipeItem::query()->create([
                    'business_id' => $lockedProduct->business_id,
                    'recipe_id' => $newRecipe->id,
                    'ingredient_id' => $ingredientId,
                    'quantity' => $qtyString,
                ]);

                $afterItems[] = [
                    'ingredient_id' => $ingredientId,
                    'quantity' => $qtyString,
                ];
            }

            AuditLogger::log(
                action: 'RECIPE_UPDATED',
                resource: $newRecipe,
                before: $beforeData,
                after: [
                    'recipe_id' => $newRecipe->id,
                    'product_id' => $lockedProduct->id,
                    'version' => $newRecipe->version,
                    'previous_version' => $previousRecipe?->version,
                    'is_active' => true,
                    'items' => $afterItems,
                ],
                userId: $userId,
                businessId: (int) $lockedProduct->business_id,
            );

            return $newRecipe->load(['items.ingredient.baseUnit']);
        });
    }
}
