<?php

namespace App\Modules\Catalog\Product\Http\Requests;

use App\Modules\Platform\User\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

abstract class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $price = 'Harga harus bilangan bulat ≥ 0.';
        $image = 'Gambar maksimal 2 MB (jpg, png, webp).';

        return [
            'sku.unique' => 'SKU sudah digunakan.',
            'selling_price.required' => $price,
            'selling_price.integer' => $price,
            'selling_price.min' => $price,
            'image.image' => $image,
            'image.mimes' => $image,
            'image.max' => $image,
            'image.uploaded' => $image,
        ];
    }

    public function uploadedImage(): ?UploadedFile
    {
        $file = $this->file('image');

        return $file instanceof UploadedFile ? $file : null;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return Arr::except($this->validated(), ['image']);
    }

    protected function businessId(): int
    {
        $user = $this->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user->business_id;
    }
}
