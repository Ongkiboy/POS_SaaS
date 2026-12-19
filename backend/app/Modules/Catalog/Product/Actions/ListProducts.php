<?php

namespace App\Modules\Catalog\Product\Actions;

use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Platform\Tenant\TenantQuery;
use Illuminate\Database\Eloquent\Collection;

class ListProducts
{
    /** @return Collection<int, Product> */
    public function handle(?int $categoryId = null, ?string $status = null): Collection
    {
        $products = Product::query()
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        if ($products->isNotEmpty()) {
            $activeRecipeProductIds = TenantQuery::table('recipes')
                ->where('is_active', true)
                ->whereIn('product_id', $products->pluck('id')->all())
                ->pluck('product_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->flip()
                ->all();

            foreach ($products as $product) {
                $product->setAttribute('has_active_recipe', isset($activeRecipeProductIds[(int) $product->id]));
            }
        }

        return $products;
    }
}
