<?php

namespace App\Modules\Inventory\Recipe\Http\Resources;

use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RecipeResource extends JsonResource
{
    public function __construct(
        private readonly Product $product,
        private readonly ?Recipe $recipe,
        private readonly bool $includeHpp,
        private readonly int $hpp = 0,
    ) {
        parent::__construct($recipe);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $recipe = $this->recipe;

        $data = [
            'id' => $recipe?->id,
            'product_id' => $this->product->id,
            'version' => $recipe?->version,
            'is_active' => $recipe !== null ? $recipe->is_active : false,
            'has_recipe' => $recipe !== null,
            'no_recipe' => $recipe === null,
            'created_by' => $recipe?->created_by,
            'created_at' => $recipe?->created_at?->toISOString(),
            'items' => $recipe !== null
                ? $recipe->items->map(
                    fn (RecipeItem $item): array => (new RecipeItemResource($item, $this->includeHpp))->toArray($request)
                )->values()->all()
                : [],
        ];

        // HPP hanya dikembalikan untuk role dengan izin recipes.manage (Owner/Manager).
        if ($this->includeHpp) {
            $data['hpp'] = $this->hpp;
        }

        return $data;
    }
}
