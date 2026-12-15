<?php

namespace App\Modules\Catalog\Product\Http\Resources;

use App\Modules\Catalog\Product\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read int $id
 * @property-read int $category_id
 * @property-read string $sku
 * @property-read string $name
 * @property-read string|null $description
 * @property-read int $selling_price
 * @property-read string $status
 * @property-read string|null $image_path
 * @property-read CarbonInterface|null $created_at
 * @property-read CarbonInterface|null $updated_at
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description,
            'selling_price' => $this->selling_price,
            'status' => $this->status,
            'image_path' => $this->image_path,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
