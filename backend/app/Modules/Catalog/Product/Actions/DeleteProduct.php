<?php

namespace App\Modules\Catalog\Product\Actions;

use App\Modules\Catalog\Product\Models\Product;
use Illuminate\Support\Facades\DB;

class DeleteProduct
{
    public function handle(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $product->delete();
        });
    }
}
