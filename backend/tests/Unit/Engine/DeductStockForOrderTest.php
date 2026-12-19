<?php

use App\Modules\Catalog\Category\Models\Category;
use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Engine\Actions\DeductStockForOrder;
use App\Modules\Engine\Services\RecipeUsageCalculator;
use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Ingredient\Models\Unit;
use App\Modules\Inventory\Recipe\Actions\SaveProductRecipe;
use App\Modules\Inventory\Stock\Models\StockBalance;
use App\Modules\Inventory\Stock\Models\StockMovement;
use App\Modules\Inventory\Stock\Services\StockService;
use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Platform\Tenant\TenantContext;
use App\Modules\Sales\Order\Models\Order;
use App\Modules\Sales\Order\Models\OrderItem;
use App\Modules\Shift\Models\Shift;
use App\Support\Exceptions\InsufficientStock;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(UnitSeeder::class);
    $this->business = rbacSeededBusiness();
    $this->owner = rbacUserWithRole($this->business, 'OWNER');
    $this->outlet = Outlet::factory()->for($this->business)->create([
        'allow_negative_stock' => true,
    ]);
    $this->shift = Shift::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $this->outlet->id,
        'cashier_id' => $this->owner->id,
    ]);

    app(TenantContext::class)->set($this->business->id);

    $this->gram = Unit::query()->where('code', 'g')->firstOrFail();
    $this->ml = Unit::query()->where('code', 'ml')->firstOrFail();
    $this->category = Category::factory()->create(['business_id' => $this->business->id]);

    $this->kopi = Ingredient::factory()->for($this->business)->create([
        'sku' => 'DED-KOPI',
        'name' => 'Biji Kopi',
        'base_unit_id' => $this->gram->id,
        'last_cost' => '250.0000',
    ]);
    $this->susu = Ingredient::factory()->for($this->business)->create([
        'sku' => 'DED-SUSU',
        'name' => 'Susu UHT',
        'base_unit_id' => $this->ml->id,
        'last_cost' => '20.0000',
    ]);

    $this->esKopi = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'DED-PROD-1',
        'name' => 'Es Kopi Susu',
        'selling_price' => 22000,
    ]);
    $this->latte = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'DED-PROD-2',
        'name' => 'Caffe Latte',
        'selling_price' => 24000,
    ]);

    $saveRecipe = new SaveProductRecipe;
    // Es Kopi: Kopi 18g, Susu 150ml -> HPP = 18*250 + 150*20 = 4500 + 3000 = 7500
    $this->esKopiRecipe = $saveRecipe->handle($this->esKopi, [
        ['ingredient_id' => $this->susu->id, 'quantity' => '150.0000'],
        ['ingredient_id' => $this->kopi->id, 'quantity' => '18.0000'],
    ], $this->owner->id);

    // Latte: Kopi 20g, Susu 200ml -> HPP = 20*250 + 200*20 = 9000
    $this->latteRecipe = $saveRecipe->handle($this->latte, [
        ['ingredient_id' => $this->kopi->id, 'quantity' => '20.0000'],
        ['ingredient_id' => $this->susu->id, 'quantity' => '200.0000'],
    ], $this->owner->id);

    $this->stockService = new StockService;
    $this->stockService->apply('OPENING', $this->outlet->id, $this->kopi->id, '1000.0000', 'OPENING', 1);
    $this->stockService->apply('OPENING', $this->outlet->id, $this->susu->id, '5000.0000', 'OPENING', 1);

    $this->deductor = new DeductStockForOrder(new RecipeUsageCalculator, $this->stockService);
});

it('memotong stok urut ingredient_id dan mencatat movement SALE idempoten per order (ADR-002, SEQ-PAY-01, BR-009)', function () {
    /** @var Order $order */
    $order = Order::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $this->outlet->id,
        'shift_id' => $this->shift->id,
        'cashier_id' => $this->owner->id,
    ]);

    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->esKopi->id,
        'recipe_id' => $this->esKopiRecipe->id,
        'product_name_snapshot' => $this->esKopi->name,
        'sku_snapshot' => $this->esKopi->sku,
        'unit_price' => 22000,
        'unit_cost_snapshot' => 7500,
        'quantity' => 2,
        'line_total' => 44000,
    ]);

    DB::enableQueryLog();
    DB::flushQueryLog();

    $movements = $this->deductor->handle($order->id, $this->outlet->id, $this->owner->id);

    $lockIngredientOrder = [];
    foreach (DB::getQueryLog() as $entry) {
        if (str_contains($entry['query'], 'stock_balances') && str_contains($entry['query'], 'for update')) {
            $bindings = $entry['bindings'];
            if (count($bindings) >= 2) {
                $lockIngredientOrder[] = (int) $bindings[1];
            }
        }
    }
    DB::disableQueryLog();

    $expectedSorted = [min($this->kopi->id, $this->susu->id), max($this->kopi->id, $this->susu->id)];
    expect($lockIngredientOrder)->toBe($expectedSorted);

    expect($movements)->toHaveCount(2);
    expect(array_map(fn (StockMovement $m): int => (int) $m->ingredient_id, $movements))->toBe($expectedSorted);

    expect($this->stockService->getBalance($this->outlet->id, $this->kopi->id))->toBe('964.0000')
        ->and($this->stockService->getBalance($this->outlet->id, $this->susu->id))->toBe('4700.0000');

    // Panggil ulang (idempotensi): tidak ada baris baru, balance tidak terpotong ulang
    $replay = $this->deductor->handle($order->id, $this->outlet->id, $this->owner->id);

    expect(array_map(fn (StockMovement $m): int => (int) $m->id, $replay))
        ->toBe(array_map(fn (StockMovement $m): int => (int) $m->id, $movements));

    expect(StockMovement::query()->where('reference_type', 'ORDER')->where('reference_id', $order->id)->count())->toBe(2)
        ->and($this->stockService->getBalance($this->outlet->id, $this->kopi->id))->toBe('964.0000')
        ->and($this->stockService->getBalance($this->outlet->id, $this->susu->id))->toBe('4700.0000');
});

it('dua order dengan bahan sama pada urutan terbalik mengunci ingredient_id terurut tanpa deadlock dan balance = SUM(movements) (AC1, TC-ENG-005)', function () {
    /** @var Order $order1 */
    $order1 = Order::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $this->outlet->id,
        'shift_id' => $this->shift->id,
        'cashier_id' => $this->owner->id,
    ]);
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order1->id,
        'product_id' => $this->esKopi->id,
        'recipe_id' => $this->esKopiRecipe->id,
        'product_name_snapshot' => $this->esKopi->name,
        'sku_snapshot' => $this->esKopi->sku,
        'unit_price' => 22000,
        'unit_cost_snapshot' => 7500,
        'quantity' => 3, // Kopi 54, Susu 450
        'line_total' => 66000,
    ]);

    /** @var Order $order2 */
    $order2 = Order::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $this->outlet->id,
        'shift_id' => $this->shift->id,
        'cashier_id' => $this->owner->id,
    ]);
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order2->id,
        'product_id' => $this->latte->id,
        'recipe_id' => $this->latteRecipe->id,
        'product_name_snapshot' => $this->latte->name,
        'sku_snapshot' => $this->latte->sku,
        'unit_price' => 24000,
        'unit_cost_snapshot' => 9000,
        'quantity' => 2, // Kopi 40, Susu 400
        'line_total' => 48000,
    ]);

    $this->deductor->handle($order1->id);
    $this->deductor->handle($order2->id);

    // Kopi: 1000 - 54 - 40 = 906.0000
    // Susu: 5000 - 450 - 400 = 4150.0000
    expect($this->stockService->getBalance($this->outlet->id, $this->kopi->id))->toBe('906.0000')
        ->and($this->stockService->getBalance($this->outlet->id, $this->susu->id))->toBe('4150.0000');

    // Verifikasi invariant balance = SUM(movements) untuk semua bahan
    foreach ([$this->kopi->id, $this->susu->id] as $ingId) {
        $sumMovements = (string) StockMovement::query()
            ->where('outlet_id', $this->outlet->id)
            ->where('ingredient_id', $ingId)
            ->sum('quantity_delta');

        $balance = StockBalance::query()
            ->where('outlet_id', $this->outlet->id)
            ->where('ingredient_id', $ingId)
            ->value('quantity');

        expect(bcadd($sumMovements, '0', 4))->toBe((string) $balance);
    }
});

it('movement SALE unit_cost memakai biaya dari snapshot order (BR-051), bukan last_cost saat bayar (AC2)', function () {
    $kopiTunggal = Ingredient::factory()->for($this->business)->create([
        'sku' => 'SNAP-KOPI',
        'name' => 'Kopi Spesialti',
        'base_unit_id' => $this->gram->id,
        'last_cost' => '250.0000',
    ]);
    $this->stockService->apply('OPENING', $this->outlet->id, $kopiTunggal->id, '500.0000', 'OPENING', 1);

    $singleIngProduct = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'SNAP-PROD',
        'name' => 'Espresso Single',
        'selling_price' => 15000,
    ]);
    $recipe = (new SaveProductRecipe)->handle($singleIngProduct, [
        ['ingredient_id' => $kopiTunggal->id, 'quantity' => '18.0000'],
    ], $this->owner->id);

    // Order dibuat saat last_cost = 250 -> unit_cost_snapshot = 18 * 250 = 4500
    /** @var Order $order */
    $order = Order::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $this->outlet->id,
        'shift_id' => $this->shift->id,
        'cashier_id' => $this->owner->id,
    ]);
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $singleIngProduct->id,
        'recipe_id' => $recipe->id,
        'product_name_snapshot' => $singleIngProduct->name,
        'sku_snapshot' => $singleIngProduct->sku,
        'unit_price' => 15000,
        'unit_cost_snapshot' => 4500,
        'quantity' => 2,
        'line_total' => 30000,
    ]);

    // Harga beli bahan naik drastis sebelum kasir membayar order (last_cost berubah ke 500)
    $kopiTunggal->update(['last_cost' => '500.0000']);

    $movements = $this->deductor->handle($order->id, $this->outlet->id, $this->owner->id);

    expect($movements)->toHaveCount(1)
        ->and($movements[0]->type)->toBe('SALE')
        ->and($movements[0]->quantity_delta)->toBe('-36.0000')
        // Harus memakai 250.0000 dari snapshot order, BUKAN 500.0000
        ->and($movements[0]->unit_cost)->toBe('250.0000');
});

it('menggunakan override ingredientUnitCosts eksplisit jika diberikan (BR-051)', function () {
    /** @var Order $order */
    $order = Order::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $this->outlet->id,
        'shift_id' => $this->shift->id,
        'cashier_id' => $this->owner->id,
    ]);
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->esKopi->id,
        'recipe_id' => $this->esKopiRecipe->id,
        'product_name_snapshot' => $this->esKopi->name,
        'sku_snapshot' => $this->esKopi->sku,
        'unit_price' => 22000,
        'unit_cost_snapshot' => 7500,
        'quantity' => 1,
        'line_total' => 22000,
    ]);

    // Naikkan last_cost di DB agar berbeda dari snapshot eksplisit
    $this->kopi->update(['last_cost' => '400.0000']);
    $this->susu->update(['last_cost' => '35.0000']);

    $movements = $this->deductor->handle(
        orderId: $order->id,
        outletId: $this->outlet->id,
        userId: $this->owner->id,
        ingredientUnitCosts: [
            $this->kopi->id => '250.0000',
            $this->susu->id => '20.0000',
        ],
    );

    $costByIng = [];
    foreach ($movements as $m) {
        $costByIng[(int) $m->ingredient_id] = (string) $m->unit_cost;
    }

    expect($costByIng[$this->kopi->id])->toBe('250.0000')
        ->and($costByIng[$this->susu->id])->toBe('20.0000');
});

it('rollback total bila salah satu bahan kurang dan allow_negative_stock false (SEQ-PAY-01, BR-011)', function () {
    $strictOutlet = Outlet::factory()->for($this->business)->create([
        'allow_negative_stock' => false,
    ]);
    $strictShift = Shift::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $strictOutlet->id,
        'cashier_id' => $this->owner->id,
    ]);

    // Bahan pertama cukup (100g), bahan kedua kurang (hanya 10ml padahal butuh 150ml)
    $this->stockService->apply('OPENING', $strictOutlet->id, $this->kopi->id, '100.0000', 'OPENING', 1);
    $this->stockService->apply('OPENING', $strictOutlet->id, $this->susu->id, '10.0000', 'OPENING', 1);

    /** @var Order $order */
    $order = Order::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $strictOutlet->id,
        'shift_id' => $strictShift->id,
        'cashier_id' => $this->owner->id,
    ]);
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->esKopi->id,
        'recipe_id' => $this->esKopiRecipe->id,
        'product_name_snapshot' => $this->esKopi->name,
        'sku_snapshot' => $this->esKopi->sku,
        'unit_price' => 22000,
        'unit_cost_snapshot' => 7500,
        'quantity' => 1,
        'line_total' => 22000,
    ]);

    expect(fn () => $this->deductor->handle($order->id, $strictOutlet->id, $this->owner->id))
        ->toThrow(InsufficientStock::class);

    // Transaksi ter-rollback penuh: tidak ada movement SALE dan saldo bahan pertama tetap 100.0000
    expect(StockMovement::query()->where('reference_type', 'ORDER')->where('reference_id', $order->id)->count())->toBe(0)
        ->and($this->stockService->getBalance($strictOutlet->id, $this->kopi->id))->toBe('100.0000')
        ->and($this->stockService->getBalance($strictOutlet->id, $this->susu->id))->toBe('10.0000');
});

it('melewati produk tanpa recipe dan mengisolasi tenant lain saat deduct', function () {
    $water = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'NO-REC-WATER',
        'name' => 'Air Mineral',
        'selling_price' => 8000,
    ]);

    /** @var Order $orderNoRecipe */
    $orderNoRecipe = Order::factory()->create([
        'business_id' => $this->business->id,
        'outlet_id' => $this->outlet->id,
        'shift_id' => $this->shift->id,
        'cashier_id' => $this->owner->id,
    ]);
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $orderNoRecipe->id,
        'product_id' => $water->id,
        'recipe_id' => null,
        'product_name_snapshot' => $water->name,
        'sku_snapshot' => $water->sku,
        'unit_price' => 8000,
        'unit_cost_snapshot' => 0,
        'quantity' => 3,
        'line_total' => 24000,
    ]);

    expect($this->deductor->handle($orderNoRecipe->id))->toBe([]);

    // Order milik business lain tidak diproses
    $otherBusiness = rbacSeededBusiness();
    $otherOrder = app(TenantContext::class)->runAs($otherBusiness->id, fn () => Order::factory()->create([
        'business_id' => $otherBusiness->id,
    ]));

    expect($this->deductor->handle($otherOrder->id))->toBe([]);
});
