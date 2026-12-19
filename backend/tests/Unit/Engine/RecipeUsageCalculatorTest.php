<?php

use App\Modules\Catalog\Category\Models\Category;
use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Engine\Data\IngredientUsage;
use App\Modules\Engine\Data\OrderItemUsageInput;
use App\Modules\Engine\Services\RecipeUsageCalculator;
use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Ingredient\Models\Unit;
use App\Modules\Inventory\Recipe\Actions\SaveProductRecipe;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use App\Modules\Platform\Tenant\TenantContext;
use App\Modules\Sales\Order\Models\Order;
use App\Modules\Sales\Order\Models\OrderItem;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(UnitSeeder::class);
    $this->business = rbacSeededBusiness();
    $this->owner = rbacUserWithRole($this->business, 'OWNER');

    app(TenantContext::class)->set($this->business->id);

    $this->gram = Unit::query()->where('code', 'g')->firstOrFail();
    $this->ml = Unit::query()->where('code', 'ml')->firstOrFail();
    $this->category = Category::factory()->create(['business_id' => $this->business->id]);

    // Buat bahan dengan urutan ID yang diketahui untuk menguji agregasi dan pengurutan
    $this->gula = Ingredient::factory()->for($this->business)->create([
        'sku' => 'ENG-GULA',
        'name' => 'Gula Aren',
        'base_unit_id' => $this->gram->id,
    ]);
    $this->kopi = Ingredient::factory()->for($this->business)->create([
        'sku' => 'ENG-KOPI',
        'name' => 'Biji Kopi',
        'base_unit_id' => $this->gram->id,
    ]);
    $this->susu = Ingredient::factory()->for($this->business)->create([
        'sku' => 'ENG-SUSU',
        'name' => 'Susu UHT',
        'base_unit_id' => $this->ml->id,
    ]);

    $this->esKopi = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'PROD-KOPI',
        'name' => 'Es Kopi Susu',
        'selling_price' => 22000,
    ]);

    $this->americano = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'PROD-AMER',
        'name' => 'Americano',
        'selling_price' => 18000,
    ]);

    $this->airMineral = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'PROD-WATER',
        'name' => 'Air Mineral',
        'selling_price' => 8000,
    ]);

    $saveRecipe = new SaveProductRecipe;

    // Recipe Es Kopi Susu: Kopi 18g, Susu 150.5ml, Gula 15.25g
    $this->kopiRecipe = $saveRecipe->handle($this->esKopi, [
        ['ingredient_id' => $this->kopi->id, 'quantity' => '18.0000'],
        ['ingredient_id' => $this->susu->id, 'quantity' => '150.5000'],
        ['ingredient_id' => $this->gula->id, 'quantity' => '15.2500'],
    ], $this->owner->id);

    // Recipe Americano: Kopi 18.25g
    $this->amerRecipe = $saveRecipe->handle($this->americano, [
        ['ingredient_id' => $this->kopi->id, 'quantity' => '18.2500'],
    ], $this->owner->id);

    $this->calculator = new RecipeUsageCalculator;
});

it('mengagregat bahan yang sama lintas item & qty menjadi satu angka dan terurut ingredient_id (AC1, TC-ENG-001, BR-009)', function () {
    // 2x Es Kopi Susu + 3x Americano:
    // Kopi = (2 * 18) + (3 * 18.25) = 36 + 54.75 = 90.7500
    // Susu = 2 * 150.5 = 301.0000
    // Gula = 2 * 15.25 = 30.5000
    $usages = $this->calculator->calculate([
        new OrderItemUsageInput(recipeId: $this->kopiRecipe->id, quantity: 2, productId: $this->esKopi->id),
        new OrderItemUsageInput(recipeId: $this->amerRecipe->id, quantity: 3, productId: $this->americano->id),
    ]);

    expect($usages)->toHaveCount(3)
        ->each->toBeInstanceOf(IngredientUsage::class);

    // Harus urut menaik berdasarkan ingredient_id
    $ingredientIds = array_map(fn (IngredientUsage $u): int => $u->ingredientId, $usages);
    $sortedIds = $ingredientIds;
    sort($sortedIds);
    expect($ingredientIds)->toBe($sortedIds);

    $byIngredient = [];
    foreach ($usages as $usage) {
        $byIngredient[$usage->ingredientId] = $usage->quantity->toString();
    }

    expect($byIngredient[$this->kopi->id])->toBe('90.7500')
        ->and($byIngredient[$this->susu->id])->toBe('301.0000')
        ->and($byIngredient[$this->gula->id])->toBe('30.5000');
});

it('melewati produk tanpa recipe (recipe_id null) tanpa error dan tanpa baris nol (AC2, TC-ENG-002, BR-010)', function () {
    // Order hanya berisi Air Mineral (tanpa recipe) -> array kosong
    expect($this->calculator->calculate([
        new OrderItemUsageInput(recipeId: null, quantity: 4, productId: $this->airMineral->id),
    ]))->toBe([]);

    // Campuran item dengan recipe dan item tanpa recipe
    $usages = $this->calculator->calculate([
        new OrderItemUsageInput(recipeId: null, quantity: 5, productId: $this->airMineral->id),
        new OrderItemUsageInput(recipeId: $this->amerRecipe->id, quantity: 2, productId: $this->americano->id),
    ]);

    expect($usages)->toHaveCount(1)
        ->and($usages[0]->ingredientId)->toBe($this->kopi->id)
        ->and($usages[0]->quantity->toString())->toBe('36.5000');
});

it('memakai versi recipe snapshot pada order lama walau recipe produk diubah ke versi baru (TC-ENG-003, BR-013)', function () {
    // Buat order memakai versi 1 (Kopi 18g, Susu 150.5ml, Gula 15.25g)
    /** @var Order $order */
    $order = Order::factory()->create(['business_id' => $this->business->id]);

    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->esKopi->id,
        'recipe_id' => $this->kopiRecipe->id, // snapshot versi 1
        'product_name_snapshot' => $this->esKopi->name,
        'sku_snapshot' => $this->esKopi->sku,
        'unit_price' => $this->esKopi->selling_price,
        'unit_cost_snapshot' => 0,
        'quantity' => 2,
        'line_total' => 44000,
    ]);

    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->airMineral->id,
        'recipe_id' => null, // tanpa recipe -> dilewati
        'product_name_snapshot' => $this->airMineral->name,
        'sku_snapshot' => $this->airMineral->sku,
        'unit_price' => $this->airMineral->selling_price,
        'unit_cost_snapshot' => 0,
        'quantity' => 3,
        'line_total' => 24000,
    ]);

    // Manager mengedit recipe Es Kopi Susu menjadi versi 2 (Kopi naik ke 30g, tanpa Gula)
    $v2Recipe = (new SaveProductRecipe)->handle($this->esKopi, [
        ['ingredient_id' => $this->kopi->id, 'quantity' => '30.0000'],
        ['ingredient_id' => $this->susu->id, 'quantity' => '200.0000'],
    ], $this->owner->id);

    expect($v2Recipe->version)->toBe(2)
        ->and($this->kopiRecipe->fresh()->is_active)->toBeFalse();

    // Order lama tetap dihitung dengan recipe versi 1 snapshot!
    $usages = $this->calculator->calculateForOrderId($order->id, $this->business->id);

    $byIngredient = [];
    foreach ($usages as $usage) {
        $byIngredient[$usage->ingredientId] = $usage->quantity->toString();
    }

    expect($byIngredient)->toBe([
        $this->gula->id => '30.5000',
        $this->kopi->id => '36.0000',
        $this->susu->id => '301.0000',
    ]);
});

it('mengagregat dua baris order_items dengan produk sama maupun beda secara presisi 4 desimal (FR-ENG-001)', function () {
    /** @var Order $order */
    $order = Order::factory()->create(['business_id' => $this->business->id]);

    // Item 1: Es Kopi Susu qty 1 (Kopi 18.0000)
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->esKopi->id,
        'recipe_id' => $this->kopiRecipe->id,
        'product_name_snapshot' => $this->esKopi->name,
        'sku_snapshot' => $this->esKopi->sku,
        'unit_price' => 22000,
        'unit_cost_snapshot' => 0,
        'quantity' => 1,
        'line_total' => 22000,
    ]);

    // Item 2: Es Kopi Susu (catatan berbeda) qty 2 (Kopi 36.0000)
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->esKopi->id,
        'recipe_id' => $this->kopiRecipe->id,
        'product_name_snapshot' => $this->esKopi->name,
        'sku_snapshot' => $this->esKopi->sku,
        'unit_price' => 22000,
        'unit_cost_snapshot' => 0,
        'quantity' => 2,
        'line_total' => 44000,
    ]);

    // Item 3: Americano qty 1 (Kopi 18.2500)
    OrderItem::query()->create([
        'business_id' => $this->business->id,
        'order_id' => $order->id,
        'product_id' => $this->americano->id,
        'recipe_id' => $this->amerRecipe->id,
        'product_name_snapshot' => $this->americano->name,
        'sku_snapshot' => $this->americano->sku,
        'unit_price' => 18000,
        'unit_cost_snapshot' => 0,
        'quantity' => 1,
        'line_total' => 18000,
    ]);

    $usages = $this->calculator->calculateForOrderId($order->id);

    $byIngredient = [];
    foreach ($usages as $usage) {
        $byIngredient[$usage->ingredientId] = $usage->quantity->toString();
    }

    // Kopi: 1*18 + 2*18 + 1*18.25 = 72.2500
    // Susu: 3 * 150.5 = 451.5000
    // Gula: 3 * 15.25 = 45.7500
    expect($byIngredient)->toBe([
        $this->gula->id => '45.7500',
        $this->kopi->id => '72.2500',
        $this->susu->id => '451.5000',
    ]);
});

it('mengisolasi tenant saat menghitung pemakaian order berdasarkan order_id', function () {
    $otherBusiness = rbacSeededBusiness();
    $otherOwner = rbacUserWithRole($otherBusiness, 'OWNER');

    $otherOrder = app(TenantContext::class)->runAs($otherBusiness->id, function () use ($otherBusiness, $otherOwner): Order {
        $cat = Category::factory()->create(['business_id' => $otherBusiness->id]);
        $prod = Product::factory()->create(['business_id' => $otherBusiness->id, 'category_id' => $cat->id]);
        $ing = Ingredient::factory()->for($otherBusiness)->create(['base_unit_id' => $this->gram->id]);

        /** @var Recipe $rec */
        $rec = Recipe::query()->create([
            'business_id' => $otherBusiness->id,
            'product_id' => $prod->id,
            'version' => 1,
            'is_active' => true,
            'created_by' => $otherOwner->id,
        ]);
        RecipeItem::query()->create([
            'business_id' => $otherBusiness->id,
            'recipe_id' => $rec->id,
            'ingredient_id' => $ing->id,
            'quantity' => '10.0000',
        ]);

        /** @var Order $order */
        $order = Order::factory()->create(['business_id' => $otherBusiness->id]);
        OrderItem::query()->create([
            'business_id' => $otherBusiness->id,
            'order_id' => $order->id,
            'product_id' => $prod->id,
            'recipe_id' => $rec->id,
            'product_name_snapshot' => $prod->name,
            'sku_snapshot' => $prod->sku,
            'unit_price' => 10000,
            'unit_cost_snapshot' => 0,
            'quantity' => 2,
            'line_total' => 20000,
        ]);

        return $order;
    });

    // Di konteks $this->business, order milik $otherBusiness tidak boleh terbaca
    expect($this->calculator->calculateForOrderId($otherOrder->id))->toBe([]);

    // Di konteks $otherBusiness, terhitung 20.0000
    $foreignUsages = $this->calculator->calculateForOrderId($otherOrder->id, $otherBusiness->id);
    expect($foreignUsages)->toHaveCount(1)
        ->and($foreignUsages[0]->quantity->toString())->toBe('20.0000');
});
