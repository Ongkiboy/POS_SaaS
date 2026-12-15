<?php

namespace App\Modules\Platform\Outlet\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Kode outlet sengaja tidak bisa diubah di sini (aturan "tidak berubah setelah ada order").
 */
class UpdateOutletRequest extends OutletRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'timezone' => ['sometimes', 'timezone'],
            'status' => ['sometimes', Rule::in(['ACTIVE', 'INACTIVE'])],
        ];
    }
}
