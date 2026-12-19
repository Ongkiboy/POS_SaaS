<?php

namespace App\Modules\Inventory\Recipe\Http\Resources;

use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Ingredient\Models\Unit;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property RecipeItem $resource
 */
final class RecipeItemResource extends JsonResource
{
    public function __construct(
        RecipeItem $item,
        private readonly bool $includeHpp = false,
    ) {
        parent::__construct($item);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        $ingredient = $item->ingredient;
        $baseUnit = $ingredient instanceof Ingredient ? $ingredient->baseUnit : null;

        $ingredientPayload = null;
        if ($ingredient instanceof Ingredient) {
            $ingredientPayload = [
                'id' => $ingredient->id,
                'sku' => $ingredient->sku,
                'name' => $ingredient->name,
                'base_unit' => $baseUnit instanceof Unit ? [
                    'id' => $baseUnit->id,
                    'code' => $baseUnit->code,
                    'name' => $baseUnit->name,
                ] : null,
            ];

            if ($this->includeHpp) {
                $ingredientPayload['last_cost'] = (string) $ingredient->last_cost;
            }
        }

        return [
            'id' => $item->id,
            'ingredient_id' => $item->ingredient_id,
            'quantity' => (string) $item->quantity,
            'ingredient' => $ingredientPayload,
        ];
    }
}
