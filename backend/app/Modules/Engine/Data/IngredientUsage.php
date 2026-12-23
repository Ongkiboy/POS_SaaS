<?php

namespace App\Modules\Engine\Data;

use App\Support\Quantity;

/**
 * Agregat kebutuhan pemakaian per ingredient untuk satu order.
 */
final readonly class IngredientUsage
{
    public function __construct(
        public int $ingredientId,
        public Quantity $quantity,
    ) {}
}
