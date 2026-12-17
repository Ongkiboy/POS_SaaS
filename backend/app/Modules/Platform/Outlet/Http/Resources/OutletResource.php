<?php

namespace App\Modules\Platform\Outlet\Http\Resources;

use App\Modules\Platform\Outlet\Models\Outlet;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read int $id
 * @property-read string $code
 * @property-read string $name
 * @property-read string|null $address
 * @property-read string $timezone
 * @property-read string $status
 * @property-read CarbonInterface|null $created_at
 * @property-read CarbonInterface|null $updated_at
 *
 * @mixin Outlet
 */
class OutletResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'timezone' => $this->timezone,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
