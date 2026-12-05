<?php

use App\Modules\Catalog\Product\ProductModule;
use App\Modules\Catalog\Category\CategoryModule;
use App\Modules\Platform\Auth\AuthModule;
use App\Modules\Platform\Rbac\RbacModule;
use App\Modules\Platform\Tenant\TenantModule;

return [
    /*
     * Modul aktif. Registrasi eksplisit (bukan scan folder), aman untuk
     * config:cache dan route:cache. Payments\Gateway (Phase 2) sengaja tidak didaftarkan.
     */
    'enabled' => [
        TenantModule::class,
        RbacModule::class,
        AuthModule::class,
        ProductModule::class,
        CategoryModule::class,
    ],
];
