<?php

namespace App\Modules\Catalog\Category;

use App\Support\Module\BaseModule;

class CategoryModule extends BaseModule
{
    public function routes(): ?string
    {
        return __DIR__.'/routes.php';
    }
}
