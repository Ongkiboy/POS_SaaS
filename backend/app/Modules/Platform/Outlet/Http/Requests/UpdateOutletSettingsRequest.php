<?php

namespace App\Modules\Platform\Outlet\Http\Requests;

use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Platform\Rbac\Services\AccessRules;
use Illuminate\Validation\Rule;

class UpdateOutletSettingsRequest extends OutletRequest
{
    /** Field yang hanya boleh diubah Owner (BR-024, BR-036). Manager hanya pajak, service, struk. */
    private const OWNER_ONLY = ['allow_negative_stock', 'cashier_max_discount_percent', 'rounding_increment'];

    public function authorize(): bool
    {
        $user = $this->actingUser();
        $outlet = $this->route('outlet');

        if ($user === null || ! $outlet instanceof Outlet) {
            return false;
        }

        if (! app(AccessRules::class)->canAssignOutlets($user, [(int) $outlet->getKey()])) {
            return false;
        }

        return $user->hasRole('OWNER') || ! $this->hasAny(self::OWNER_ONLY);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tax_rate' => ['sometimes', 'numeric', 'between:0,100', 'decimal:0,2'],
            'service_charge_rate' => ['sometimes', 'numeric', 'between:0,100', 'decimal:0,2'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'cashier_max_discount_percent' => ['sometimes', 'numeric', 'between:0,100', 'decimal:0,2'],
            'rounding_increment' => ['sometimes', 'integer', Rule::in([0, 100, 500, 1000])],
            'receipt_header' => ['sometimes', 'nullable', 'string', 'max:255'],
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
