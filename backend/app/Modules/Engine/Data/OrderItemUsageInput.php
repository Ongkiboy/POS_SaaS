<?php

namespace App\Modules\Engine\Data;

/**
 * Input item order untuk perhitungan pemakaian bahan (tanpa ketergantungan ke modul Sales).
 */
final readonly class OrderItemUsageInput
{
    public function __construct(
        public ?int $recipeId,
        public int $quantity,
        public ?int $productId = null,
    ) {}
}
