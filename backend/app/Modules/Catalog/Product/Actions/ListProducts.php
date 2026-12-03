<?php

namespace App\Modules\Catalog\Product\Actions;

use App\Modules\Catalog\Product\Models\Product;
use Illuminate\Database\Eloquent\Collection;

class ListProducts
{
    /** @return Collection<int, Product> */
    public function handle(?int $categoryId = null, ?string $status = null): Collection
    {
        return Product::query()
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }
}
