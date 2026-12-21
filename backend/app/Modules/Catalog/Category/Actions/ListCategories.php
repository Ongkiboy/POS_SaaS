<?php

namespace App\Modules\Catalog\Category\Actions;

use App\Modules\Catalog\Category\Models\Category;
use Illuminate\Database\Eloquent\Collection;

class ListCategories
{
    /** @return Collection<int, Category> */
    public function handle(?string $status = null): Collection
    {
        return Category::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
