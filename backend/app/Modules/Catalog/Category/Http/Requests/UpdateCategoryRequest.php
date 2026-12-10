<?php

namespace App\Modules\Catalog\Category\Http\Requests;

use App\Modules\Platform\User\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100',
                Rule::unique('categories', 'name')
                    ->where('business_id', $this->businessId())
                    ->whereNull('deleted_at')
                    ->ignore($this->route('category'))],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['ACTIVE', 'INACTIVE'])],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    private function businessId(): int
    {
        $user = $this->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user->business_id;
    }
}
