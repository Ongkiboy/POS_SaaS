<?php

namespace App\Modules\Catalog\Category\Http\Requests;

use App\Modules\Platform\User\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100',
                Rule::unique('categories', 'name')
                    ->where('business_id', $this->businessId())
                    ->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])],
            'sort_order' => ['nullable', 'integer', 'min:0'],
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
