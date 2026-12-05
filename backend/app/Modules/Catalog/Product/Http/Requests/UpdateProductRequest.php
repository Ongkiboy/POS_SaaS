<?php

namespace App\Modules\Catalog\Product\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateProductRequest extends ProductRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = $this->businessId();

        return [
            'category_id' => ['sometimes', 'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId)->whereNull('deleted_at')],
            'sku' => ['sometimes', 'string', 'max:50',
                Rule::unique('products', 'sku')->where('business_id', $businessId)
                    ->whereNull('deleted_at')->ignore($this->route('product'))],
            'name' => ['sometimes', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string'],
            'selling_price' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', Rule::in(['ACTIVE', 'INACTIVE'])],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,png,webp', 'max:2048'],
        ];
    }
}
