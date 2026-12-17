<?php

namespace App\Modules\Platform\Outlet\Http\Requests;

use App\Modules\Platform\User\Models\User;
use Illuminate\Foundation\Http\FormRequest;

abstract class OutletRequest extends FormRequest
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.unique' => 'Kode outlet sudah digunakan.',
        ];
    }

    protected function actingUser(): ?User
    {
        $user = $this->user();

        return $user instanceof User ? $user : null;
    }

    protected function businessId(): int
    {
        $user = $this->actingUser();

        if ($user === null) {
            abort(401);
        }

        return $user->business_id;
    }
}
