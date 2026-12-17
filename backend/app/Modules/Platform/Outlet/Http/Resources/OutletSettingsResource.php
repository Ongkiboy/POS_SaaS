<?php

namespace App\Modules\Platform\Outlet\Http\Resources;

use App\Modules\Platform\Outlet\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read int $id
 * @property-read string $tax_rate
 * @property-read string $service_charge_rate
 * @property-read bool $allow_negative_stock
 * @property-read string $cashier_max_discount_percent
 * @property-read int $rounding_increment
 * @property-read string|null $receipt_header
 * @property-read string|null $receipt_footer
 *
 * @mixin Outlet
 */
class OutletSettingsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'outlet_id' => $this->id,
            'tax_rate' => $this->tax_rate,
            'service_charge_rate' => $this->service_charge_rate,
            'allow_negative_stock' => $this->allow_negative_stock,
            'cashier_max_discount_percent' => $this->cashier_max_discount_percent,
            'rounding_increment' => $this->rounding_increment,
            'receipt_header' => $this->receipt_header,
            'receipt_footer' => $this->receipt_footer,
        ];
    }
}
