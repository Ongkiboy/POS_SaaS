<?php

namespace App\Modules\Platform\Outlet;

use App\Support\Module\BaseModule;

class OutletModule extends BaseModule
{
    public function routes(): ?string
    {
        return __DIR__.'/routes.php';
    }
}
