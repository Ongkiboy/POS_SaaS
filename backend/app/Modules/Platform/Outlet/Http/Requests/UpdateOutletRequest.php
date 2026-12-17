<?php

namespace App\Modules\Platform\Outlet\Http\Requests;

use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Platform\Outlet\Services\OutletOrderGuard;
use Closure;
use Illuminate\Validation\Rule;

class UpdateOutletRequest extends OutletRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $outlet = $this->route('outlet');

        return [
            'code' => ['sometimes', 'string', 'max:6',
                Rule::unique('outlets', 'code')
                    ->where('business_id', $this->businessId())
                    ->ignore($outlet instanceof Outlet ? $outlet->getKey() : null),
                function (string $attribute, mixed $value, Closure $fail) use ($outlet): void {
                    if ($outlet instanceof Outlet
                        && $value !== $outlet->code
                        && app(OutletOrderGuard::class)->hasOrders($outlet)) {
                        $fail('Kode outlet tidak dapat diubah karena sudah ada transaksi.');
                    }
                },
            ],
            'name' => ['sometimes', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'timezone' => ['sometimes', 'timezone'],
            'status' => ['sometimes', Rule::in(['ACTIVE', 'INACTIVE'])],
        ];
    }
}
