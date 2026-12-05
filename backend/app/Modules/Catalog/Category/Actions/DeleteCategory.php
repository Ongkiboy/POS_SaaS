<?php

namespace App\Modules\Catalog\Category\Actions;

use App\Modules\Catalog\Category\Models\Category;
use Illuminate\Support\Facades\DB;

class DeleteCategory
{
    public function handle(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $category->delete();
        });
    }
}
