<?php

namespace App\Modules\Catalog\Category\Actions;

use App\Modules\Catalog\Category\Models\Category;
use Illuminate\Support\Facades\DB;

class CreateCategory
{
    /** @param  array<string, mixed>  $data */
    public function handle(array $data): Category
    {
        $data['sort_order'] ??= 0;

        return DB::transaction(fn (): Category => Category::create($data));
    }
}
