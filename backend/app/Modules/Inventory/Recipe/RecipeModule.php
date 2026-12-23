<?php

namespace App\Modules\Inventory\Recipe;

use App\Support\Module\BaseModule;

class RecipeModule extends BaseModule
{
    public function routes(): ?string
    {
        return __DIR__.'/routes.php';
    }
}
