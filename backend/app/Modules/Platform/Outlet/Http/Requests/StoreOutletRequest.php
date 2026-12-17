<?php

namespace App\Modules\Platform\Outlet\Http\Requests;

use Illuminate\Validation\Rule;

class StoreOutletRequest extends OutletRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Unik (business_id, code) di DB tidak memakai filter deleted_at, jadi validasi juga tidak.
            'code' => ['required', 'string', 'max:6',
                Rule::unique('outlets', 'code')->where('business_id', $this->businessId())],
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['sometimes', 'timezone'],
            'status' => ['nullable', Rule::in(['ACTIVE', 'INACTIVE'])],
        ];
    }
}
