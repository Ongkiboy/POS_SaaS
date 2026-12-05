<?php

namespace App\Modules\Catalog\Product\Http\Requests;

use Illuminate\Validation\Rule;

class StoreProductRequest extends ProductRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = $this->businessId();

        return [
            'category_id' => ['required', 'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId)->whereNull('deleted_at')],
            'sku' => ['required', 'string', 'max:50',
                Rule::unique('products', 'sku')->where('business_id', $businessId)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'selling_price' => ['required', 'integer', 'min:0'],
            'status' => ['nullable', Rule::in(['ACTIVE', 'INACTIVE'])],
            'image' => ['nullable', 'image', 'mimes:jpg,png,webp', 'max:2048'],
        ];
    }
}
