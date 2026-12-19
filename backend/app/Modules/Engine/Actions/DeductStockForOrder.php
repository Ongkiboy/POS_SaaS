<?php

namespace App\Modules\Engine\Actions;

use App\Modules\Engine\Data\IngredientUsage;
use App\Modules\Engine\Data\OrderItemUsageInput;
use App\Modules\Engine\Services\RecipeUsageCalculator;
use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use App\Modules\Inventory\Stock\Data\StockChange;
use App\Modules\Inventory\Stock\Models\StockMovement;
use App\Modules\Inventory\Stock\Services\StockService;
use App\Modules\Platform\Tenant\TenantContext;
use App\Modules\Platform\Tenant\TenantQuery;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Memotong stok bahan baku secara atomik dan idempoten saat order dibayar (ADR-002, SEQ-PAY-01, BR-009, BR-051).
 */
final class DeductStockForOrder
{
    public function __construct(
        private readonly RecipeUsageCalculator $usageCalculator,
        private readonly StockService $stockService,
    ) {}

    /**
     * Potong stok untuk seluruh item order yang memiliki recipe.
     * Urutan lock: orders FOR UPDATE → stock_balances urut ingredient_id ascending (ADR-002).
     *
     * @param  array<int, numeric-string>  $ingredientUnitCosts  Override unit_cost snapshot per ingredient_id
     * @return list<StockMovement>
     */
    public function handle(
        int $orderId,
        ?int $outletId = null,
        ?int $userId = null,
        ?int $businessId = null,
        bool $forceNegative = false,
        array $ingredientUnitCosts = [],
        ?string $note = null,
    ): array {
        if ($businessId !== null) {
            return app(TenantContext::class)->runAs(
                $businessId,
                fn (): array => $this->deductInActiveTenant(
                    orderId: $orderId,
                    outletId: $outletId,
                    userId: $userId,
                    forceNegative: $forceNegative,
                    ingredientUnitCosts: $ingredientUnitCosts,
                    note: $note,
                ),
            );
        }

        return $this->deductInActiveTenant(
            orderId: $orderId,
            outletId: $outletId,
            userId: $userId,
            forceNegative: $forceNegative,
            ingredientUnitCosts: $ingredientUnitCosts,
            note: $note,
        );
    }

    /**
     * @param  array<int, numeric-string>  $ingredientUnitCosts
     * @return list<StockMovement>
     */
    private function deductInActiveTenant(
        int $orderId,
        ?int $outletId,
        ?int $userId,
        bool $forceNegative,
        array $ingredientUnitCosts,
        ?string $note,
    ): array {
        return DB::transaction(function () use (
            $orderId,
            $outletId,
            $userId,
            $forceNegative,
            $ingredientUnitCosts,
            $note,
        ): array {
            // ADR-002: Kunci baris orders lebih dulu sebelum mengunci stock_balances.
            $orderRow = TenantQuery::table('orders')
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first(['id', 'outlet_id']);

            if ($orderRow === null) {
                return [];
            }

            $resolvedOutletId = $outletId ?? (int) $orderRow->outlet_id;

            $orderItems = TenantQuery::table('order_items')
                ->where('order_id', $orderId)
                ->get(['recipe_id', 'quantity', 'unit_cost_snapshot']);

            if ($orderItems->isEmpty()) {
                return [];
            }

            $inputs = [];
            foreach ($orderItems as $row) {
                $inputs[] = new OrderItemUsageInput(
                    recipeId: $row->recipe_id !== null ? (int) $row->recipe_id : null,
                    quantity: (int) $row->quantity,
                );
            }

            $usages = $this->usageCalculator->calculate($inputs);
            if ($usages === []) {
                return [];
            }

            $snapshotUnitCosts = $this->resolveSnapshotUnitCosts(
                orderItems: $orderItems,
                usages: $usages,
                explicitUnitCosts: $ingredientUnitCosts,
            );

            // Usages sudah terurut ingredient_id ascending dari RecipeUsageCalculator.
            $changes = [];
            foreach ($usages as $usage) {
                $changes[] = new StockChange(
                    type: 'SALE',
                    outletId: $resolvedOutletId,
                    ingredientId: $usage->ingredientId,
                    quantityDelta: $usage->quantity->negate()->toString(),
                    referenceType: 'ORDER',
                    referenceId: $orderId,
                    unitCost: $snapshotUnitCosts[$usage->ingredientId] ?? null,
                    userId: $userId,
                    note: $note,
                    forceNegative: $forceNegative,
                );
            }

            return array_values($this->stockService->applyMany($changes));
        });
    }

    /**
     * Tentukan unit_cost movement SALE per ingredient sesuai BR-051:
     * prioritas: (1) override eksplisit, (2) biaya dari snapshot order (unit_cost_snapshot),
     * (3) null agar StockService fallback ke last_cost saat unit_cost_snapshot belum diisi (0).
     *
     * @param  iterable<int, stdClass>  $orderItems
     * @param  list<IngredientUsage>  $usages
     * @param  array<int, numeric-string>  $explicitUnitCosts
     * @return array<int, string|null>
     */
    private function resolveSnapshotUnitCosts(
        iterable $orderItems,
        array $usages,
        array $explicitUnitCosts,
    ): array {
        $recipeIds = [];
        $hasSnapshotCost = false;

        foreach ($orderItems as $row) {
            if ($row->recipe_id !== null) {
                $recipeIds[(int) $row->recipe_id] = true;
            }
            if ((int) $row->unit_cost_snapshot > 0) {
                $hasSnapshotCost = true;
            }
        }

        if ($recipeIds === [] || ! $hasSnapshotCost) {
            $result = [];
            foreach ($usages as $usage) {
                $result[$usage->ingredientId] = $explicitUnitCosts[$usage->ingredientId] ?? null;
            }

            return $result;
        }

        /** @var array<int, list<RecipeItem>> $recipeItemsByRecipe */
        $recipeItemsByRecipe = RecipeItem::query()
            ->whereIn('recipe_id', array_keys($recipeIds))
            ->with('ingredient')
            ->get()
            ->groupBy('recipe_id')
            ->map(fn ($group): array => $group->values()->all())
            ->all();

        /** @var array<int, numeric-string> $costNumeratorPerIngredient */
        $costNumeratorPerIngredient = [];
        /** @var array<int, numeric-string> $qtyDenominatorPerIngredient */
        $qtyDenominatorPerIngredient = [];

        foreach ($orderItems as $row) {
            if ($row->recipe_id === null) {
                continue;
            }

            $recipeId = (int) $row->recipe_id;
            $orderQty = (int) $row->quantity;
            $unitCostSnapshot = (int) $row->unit_cost_snapshot;
            if ($orderQty <= 0 || $unitCostSnapshot <= 0) {
                continue;
            }

            $items = $recipeItemsByRecipe[$recipeId] ?? [];
            if ($items === []) {
                continue;
            }

            $currentUnitDecimal = '0.00000000';
            $totalRecipeQtyDecimal = '0.0000';
            foreach ($items as $recipeItem) {
                $ingredient = $recipeItem->ingredient;
                /** @var numeric-string $recipeQty */
                $recipeQty = (string) $recipeItem->quantity;
                $totalRecipeQtyDecimal = bcadd($totalRecipeQtyDecimal, $recipeQty, 4);

                if ($ingredient instanceof Ingredient) {
                    /** @var numeric-string $lastCost */
                    $lastCost = (string) $ingredient->last_cost;
                    $currentUnitDecimal = bcadd($currentUnitDecimal, bcmul($recipeQty, $lastCost, 8), 8);
                }
            }

            $snapshotUnchanged = Money::halfUp($currentUnitDecimal) === $unitCostSnapshot;
            $lineSnapshotTotal = bcmul((string) $unitCostSnapshot, (string) $orderQty, 8);

            foreach ($items as $recipeItem) {
                $ingredientId = (int) $recipeItem->ingredient_id;
                $usedQty = Quantity::of((string) $recipeItem->quantity)->multiplyInt($orderQty)->toString();
                $ingredient = $recipeItem->ingredient;

                if ($snapshotUnchanged && $ingredient instanceof Ingredient) {
                    /** @var numeric-string $lastCost */
                    $lastCost = (string) $ingredient->last_cost;
                    $lineIngredientCost = bcmul($usedQty, $lastCost, 8);
                } elseif (bccomp($currentUnitDecimal, '0.00000000', 8) > 0 && $ingredient instanceof Ingredient) {
                    /** @var numeric-string $lastCost */
                    $lastCost = (string) $ingredient->last_cost;
                    $currentIngredientShare = bcmul((string) $recipeItem->quantity, $lastCost, 8);
                    $ratio = bcdiv($currentIngredientShare, $currentUnitDecimal, 12);
                    $lineIngredientCost = bcmul($lineSnapshotTotal, $ratio, 8);
                } elseif (bccomp($totalRecipeQtyDecimal, '0.0000', 4) > 0) {
                    $ratio = bcdiv((string) $recipeItem->quantity, $totalRecipeQtyDecimal, 12);
                    $lineIngredientCost = bcmul($lineSnapshotTotal, $ratio, 8);
                } else {
                    $lineIngredientCost = '0.00000000';
                }

                $prevNum = $costNumeratorPerIngredient[$ingredientId] ?? '0.00000000';
                $prevDen = $qtyDenominatorPerIngredient[$ingredientId] ?? '0.0000';
                $costNumeratorPerIngredient[$ingredientId] = bcadd($prevNum, $lineIngredientCost, 8);
                $qtyDenominatorPerIngredient[$ingredientId] = bcadd($prevDen, $usedQty, 4);
            }
        }

        $result = [];
        foreach ($usages as $usage) {
            $ingId = $usage->ingredientId;
            if (isset($explicitUnitCosts[$ingId])) {
                $result[$ingId] = $explicitUnitCosts[$ingId];

                continue;
            }

            if (isset($qtyDenominatorPerIngredient[$ingId]) && bccomp($qtyDenominatorPerIngredient[$ingId], '0.0000', 4) > 0) {
                $result[$ingId] = $this->roundBcDecimalTo4($costNumeratorPerIngredient[$ingId], $qtyDenominatorPerIngredient[$ingId]);
            } else {
                $result[$ingId] = null;
            }
        }

        return $result;
    }

    /**
     * Bagi numerator ÷ denominator dan bulatkan half-up ke 4 desimal (DECIMAL(18,4)).
     *
     * @param  numeric-string  $numerator
     * @param  numeric-string  $denominator
     * @return numeric-string
     */
    private function roundBcDecimalTo4(string $numerator, string $denominator): string
    {
        $scaled = bcdiv($numerator, $denominator, 5);
        $rounded = bcadd($scaled, '0.00005', 5);

        /** @var numeric-string $result */
        $result = bcadd($rounded, '0.0000', 4);

        return $result;
    }
}
