<?php

namespace App\Modules\Inventory\Recipe\Http\Requests;

use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Platform\Tenant\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpsertRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $businessId = app(TenantContext::class)->requireId();

        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => [
                'required',
                'integer',
                Rule::exists('ingredients', 'id')
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at'),
            ],
            'items.*.quantity' => [
                'bail',
                'required',
                'numeric',
                'gt:0',
                'regex:/^-?\d+(\.\d{1,4})?$/',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Recipe minimal memiliki satu bahan.',
            'items.array' => 'Recipe minimal memiliki satu bahan.',
            'items.min' => 'Recipe minimal memiliki satu bahan.',
            'items.*.ingredient_id.required' => 'Bahan wajib dipilih.',
            'items.*.ingredient_id.integer' => 'ID bahan harus berupa bilangan bulat.',
            'items.*.ingredient_id.exists' => 'Bahan tidak ditemukan.',
            'items.*.quantity.required' => 'Jumlah bahan harus lebih dari 0.',
            'items.*.quantity.numeric' => 'Jumlah bahan harus lebih dari 0.',
            'items.*.quantity.gt' => 'Jumlah bahan harus lebih dari 0.',
            'items.*.quantity.regex' => 'Jumlah maksimal 4 desimal.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $items = $this->input('items');
            if (! is_array($items)) {
                return;
            }

            $businessId = app(TenantContext::class)->requireId();
            $seen = [];
            $duplicateIds = [];

            foreach ($items as $index => $item) {
                if (! is_array($item) || ! isset($item['ingredient_id']) || ! is_numeric($item['ingredient_id'])) {
                    continue;
                }

                $ingredientId = (int) $item['ingredient_id'];
                if (isset($seen[$ingredientId])) {
                    $duplicateIds[$index] = $ingredientId;
                } else {
                    $seen[$ingredientId] = true;
                }
            }

            if ($duplicateIds === []) {
                return;
            }

            $names = Ingredient::query()
                ->where('business_id', $businessId)
                ->whereIn('id', array_values(array_unique($duplicateIds)))
                ->pluck('name', 'id');

            foreach ($duplicateIds as $index => $ingredientId) {
                $name = $names->get($ingredientId);
                if (is_string($name)) {
                    $validator->errors()->add(
                        "items.{$index}.ingredient_id",
                        "Bahan {$name} sudah ada di recipe.",
                    );
                }
            }
        });
    }
}
