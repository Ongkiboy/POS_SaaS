<?php

namespace App\Modules\Catalog\Product;

use App\Support\Module\BaseModule;

class ProductModule extends BaseModule
{
    public function routes(): ?string
    {
        return __DIR__.'/routes.php';
    }
}
