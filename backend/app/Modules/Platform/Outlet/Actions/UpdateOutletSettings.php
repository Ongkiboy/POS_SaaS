<?php

namespace App\Modules\Platform\Outlet\Actions;

use App\Modules\Platform\Audit\Services\AuditLogger;
use App\Modules\Platform\Outlet\Models\Outlet;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateOutletSettings
{
    /** Field setting yang masuk audit SETTING_CHANGED (struk tidak diaudit). */
    private const AUDITED = [
        'tax_rate', 'service_charge_rate', 'allow_negative_stock',
        'cashier_max_discount_percent', 'rounding_increment',
    ];

    /** @param  array<string, mixed>  $data */
    public function handle(Outlet $outlet, array $data): Outlet
    {
        return DB::transaction(function () use ($outlet, $data): Outlet {
            $before = Arr::only($outlet->attributesToArray(), self::AUDITED);

            $outlet->update($data);
            $outlet->refresh();

            $after = Arr::only($outlet->attributesToArray(), self::AUDITED);

            $changed = array_values(array_filter(
                self::AUDITED,
                fn (string $key): bool => ($before[$key] ?? null) !== ($after[$key] ?? null),
            ));

            if ($changed !== []) {
                AuditLogger::log(
                    'SETTING_CHANGED',
                    $outlet,
                    Arr::only($before, $changed),
                    Arr::only($after, $changed),
                    outletId: (int) $outlet->getKey(),
                );
            }

            return $outlet;
        });
    }
}
