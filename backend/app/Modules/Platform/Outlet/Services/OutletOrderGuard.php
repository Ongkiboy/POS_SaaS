<?php

namespace App\Modules\Platform\Outlet\Services;

use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Platform\Tenant\TenantQuery;

/**
 * "Outlet sudah punya order" (FR-BIZ-002: kode outlet tidak berubah setelah ada order).
 * Lewat TenantQuery karena Platform tidak boleh bergantung pada modul Sales.
 */
class OutletOrderGuard
{
    public function hasOrders(Outlet $outlet): bool
    {
        return TenantQuery::table('orders')->where('orders.outlet_id', $outlet->getKey())->exists();
    }
}
