<?php

namespace App\Modules\Catalog\Category\Actions;

use App\Modules\Catalog\Category\Models\Category;
use Illuminate\Support\Facades\DB;

class UpdateCategory
{
    /** @param  array<string, mixed>  $data */
    public function handle(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data): Category {
            $category->update($data);

            return $category->refresh();
        });
    }
}
