<?php

namespace App\Modules\Inventory\Recipe\Data;

/**
 * Hasil perhitungan HPP per unit produk beserta modifier terpilih (FR-REC-003).
 */
final readonly class RecipeHpp
{
    public function __construct(
        public int $hpp,
        public int $productHpp,
        public int $modifierHpp,
        public bool $hasRecipe,
        public bool $noRecipe,
        public ?int $recipeId = null,
        public ?int $recipeVersion = null,
    ) {}
}
