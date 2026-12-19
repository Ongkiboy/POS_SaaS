<?php

use App\Modules\Catalog\Category\Models\Category;
use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Ingredient\Models\Unit;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use App\Modules\Platform\Audit\Models\AuditLog;
use Database\Seeders\UnitSeeder;

beforeEach(function () {
    $this->seed(UnitSeeder::class);
    $this->business = rbacSeededBusiness();
    $this->owner = rbacUserWithRole($this->business, 'OWNER');
    $this->manager = rbacUserWithRole($this->business, 'MANAGER');
    $this->inventory = rbacUserWithRole($this->business, 'INVENTORY');
    $this->kitchen = rbacUserWithRole($this->business, 'KITCHEN');
    $this->cashier = rbacUserWithRole($this->business, 'CASHIER');

    $this->gram = Unit::query()->where('code', 'g')->firstOrFail();
    $this->ml = Unit::query()->where('code', 'ml')->firstOrFail();

    $this->category = Category::factory()->create(['business_id' => $this->business->id]);
    $this->product = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'KOP-001',
        'name' => 'Es Kopi Susu',
        'selling_price' => 22000,
    ]);

    $this->kopi = Ingredient::factory()->for($this->business)->create([
        'sku' => 'ING-KOPI',
        'name' => 'Biji Kopi Arabika',
        'base_unit_id' => $this->gram->id,
        'last_cost' => '250.0000',
    ]);

    $this->susu = Ingredient::factory()->for($this->business)->create([
        'sku' => 'ING-SUSU',
        'name' => 'Susu UHT Segar',
        'base_unit_id' => $this->ml->id,
        'last_cost' => '20.0000',
    ]);

    $this->gula = Ingredient::factory()->for($this->business)->create([
        'sku' => 'ING-GULA',
        'name' => 'Gula Aren',
        'base_unit_id' => $this->gram->id,
        'last_cost' => '12.5000',
    ]);
});

it('simpan recipe pertama membuat versi 1 aktif dan mencatat audit RECIPE_UPDATED (AC1, TC-REC-001, FR-REC-001)', function () {
    $payload = [
        'items' => [
            ['ingredient_id' => $this->kopi->id, 'quantity' => '18.0000'],
            ['ingredient_id' => $this->susu->id, 'quantity' => '150'],
            ['ingredient_id' => $this->gula->id, 'quantity' => '1'],
        ],
    ];

    // HPP = (18 * 250) + (150 * 20) + (1 * 12.5) = 4500 + 3000 + 12.5 = 7512.5 -> half-up = 7513
    $response = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", $payload)
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Recipe berhasil disimpan')
        ->assertJsonPath('data.product_id', $this->product->id)
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.has_recipe', true)
        ->assertJsonPath('data.hpp', 7513);

    $recipeId = $response->json('data.id');
    expect($recipeId)->toBeInt()->toBeGreaterThan(0);

    $recipe = Recipe::query()->find($recipeId);
    expect($recipe)->not->toBeNull()
        ->and($recipe->version)->toBe(1)
        ->and($recipe->is_active)->toBeTrue()
        ->and($recipe->created_by)->toBe($this->manager->id);

    expect(RecipeItem::query()->where('recipe_id', $recipeId)->count())->toBe(3);

    $audit = AuditLog::query()
        ->where('action', 'RECIPE_UPDATED')
        ->where('resource_type', 'recipes')
        ->where('resource_id', $recipeId)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->business_id)->toBe($this->business->id)
        ->and($audit->user_id)->toBe($this->manager->id)
        ->and($audit->before_data)->toBeNull()
        ->and($audit->after_data['version'])->toBe(1)
        ->and($audit->after_data['previous_version'])->toBeNull();
});

it('edit recipe membuat version+1, menonaktifkan versi lama dalam satu transaksi, dan mencatat audit versi lama & baru (AC1, TC-REC-001, BR-013)', function () {
    // Versi 1 oleh Owner
    $v1Response = $this->actingAs($this->owner)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '18'],
                ['ingredient_id' => $this->susu->id, 'quantity' => '150'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.hpp', 7500);

    $v1Id = $v1Response->json('data.id');

    // Versi 2 oleh Manager
    $v2Response = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '20'],
                ['ingredient_id' => $this->susu->id, 'quantity' => '180'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.hpp', 8600);

    $v2Id = $v2Response->json('data.id');

    expect($v2Id)->not->toBe($v1Id);

    // Versi 1 menjadi nonaktif, item lama tetap utuh sebagai histori snapshot
    $v1 = Recipe::query()->with('items')->findOrFail($v1Id);
    $v2 = Recipe::query()->with('items')->findOrFail($v2Id);

    expect($v1->is_active)->toBeFalse()
        ->and($v1->items)->toHaveCount(2)
        ->and($v2->is_active)->toBeTrue()
        ->and($v2->items)->toHaveCount(2);

    // Hanya 1 recipe aktif untuk produk ini
    expect(Recipe::query()->where('product_id', $this->product->id)->where('is_active', true)->count())->toBe(1);

    // Audit RECIPE_UPDATED memuat before (v1) dan after (v2)
    $audit = AuditLog::query()
        ->where('action', 'RECIPE_UPDATED')
        ->where('resource_id', $v2Id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->before_data['version'])->toBe(1)
        ->and($audit->before_data['recipe_id'])->toBe($v1Id)
        ->and($audit->after_data['version'])->toBe(2)
        ->and($audit->after_data['previous_version'])->toBe(1)
        ->and($audit->after_data['recipe_id'])->toBe($v2Id);

    // GET selalu membaca versi aktif terbaru
    $this->actingAs($this->owner)
        ->getJson("/api/v1/products/{$this->product->id}/recipe")
        ->assertOk()
        ->assertJsonPath('data.id', $v2Id)
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.hpp', 8600);
});

it('GET /products/{id}/recipe untuk produk tanpa recipe mengembalikan no_recipe true dan hpp 0 bagi Owner/Manager (BE-REC-002)', function () {
    $this->actingAs($this->owner)
        ->getJson("/api/v1/products/{$this->product->id}/recipe")
        ->assertOk()
        ->assertJsonPath('data.product_id', $this->product->id)
        ->assertJsonPath('data.id', null)
        ->assertJsonPath('data.version', null)
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.has_recipe', false)
        ->assertJsonPath('data.no_recipe', true)
        ->assertJsonPath('data.items', [])
        ->assertJsonPath('data.hpp', 0);

    $this->actingAs($this->manager)
        ->getJson("/api/v1/products/{$this->product->id}/recipe")
        ->assertOk()
        ->assertJsonPath('data.no_recipe', true)
        ->assertJsonPath('data.hpp', 0);
});

it('daftar dan detail produk menandai no_recipe tanpa membocorkan HPP atau cost_price (BE-REC-002, FR-REC-003)', function () {
    $otherProduct = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'sku' => 'TEH-001',
        'name' => 'Es Teh Manis',
        'selling_price' => 10000,
    ]);

    // Simpan recipe hanya untuk $this->product, biarkan $otherProduct tanpa recipe
    $this->actingAs($this->owner)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '18'],
            ],
        ])
        ->assertOk();

    // GET /products menandai no_recipe = false untuk Kopi dan true untuk Teh, tanpa HPP/cost_price
    $listResponse = $this->actingAs($this->owner)
        ->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $items = collect($listResponse->json('data'));
    $kopiItem = $items->firstWhere('id', $this->product->id);
    $tehItem = $items->firstWhere('id', $otherProduct->id);

    expect($kopiItem['no_recipe'])->toBeFalse()
        ->and($kopiItem)->not->toHaveKey('hpp')
        ->and($kopiItem)->not->toHaveKey('cost_price')
        ->and($tehItem['no_recipe'])->toBeTrue()
        ->and($tehItem)->not->toHaveKey('hpp')
        ->and($tehItem)->not->toHaveKey('cost_price');

    // GET /products/{id} juga menandai no_recipe
    $this->actingAs($this->owner)
        ->getJson("/api/v1/products/{$otherProduct->id}")
        ->assertOk()
        ->assertJsonPath('data.no_recipe', true)
        ->assertJsonMissingPath('data.hpp')
        ->assertJsonMissingPath('data.cost_price');
});

it('Inventory dan Kitchen dapat melihat recipe aktif tanpa HPP atau field biaya (AC1, TC-REC-004, FR-REC-001)', function (string $role) {
    $this->actingAs($this->owner)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '18.5000'],
                ['ingredient_id' => $this->susu->id, 'quantity' => '150.0000'],
            ],
        ])
        ->assertOk();

    $actor = $role === 'INVENTORY' ? $this->inventory : $this->kitchen;

    $response = $this->actingAs($actor)
        ->getJson("/api/v1/products/{$this->product->id}/recipe")
        ->assertOk()
        ->assertJsonPath('data.product_id', $this->product->id)
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.has_recipe', true)
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.items.0.quantity', '18.5000')
        ->assertJsonPath('data.items.0.ingredient.name', 'Biji Kopi Arabika')
        ->assertJsonPath('data.items.0.ingredient.base_unit.code', 'g')
        ->assertJsonMissingPath('data.hpp')
        ->assertJsonMissingPath('data.cost_price')
        ->assertJsonMissingPath('data.items.0.ingredient.last_cost')
        ->assertJsonMissingPath('data.items.1.ingredient.last_cost');

    $body = (string) json_encode($response->json());
    expect($body)->not->toContain('last_cost')
        ->and($body)->not->toContain('cost_price')
        ->and($body)->not->toContain('hpp');
})->with(['INVENTORY', 'KITCHEN']);

it('Inventory dan Kitchen melihat produk tanpa recipe tanpa field HPP (TC-REC-004)', function () {
    $this->actingAs($this->kitchen)
        ->getJson("/api/v1/products/{$this->product->id}/recipe")
        ->assertOk()
        ->assertJsonPath('data.has_recipe', false)
        ->assertJsonMissingPath('data.hpp');
});

it('role tanpa recipes.manage ditolak 403 saat PUT /products/{id}/recipe (TC-REC-004, BR-032)', function (string $role) {
    $actor = match ($role) {
        'INVENTORY' => $this->inventory,
        'KITCHEN' => $this->kitchen,
        'CASHIER' => $this->cashier,
    };

    $this->actingAs($actor)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '18'],
            ],
        ])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    expect(Recipe::query()->count())->toBe(0);
})->with(['INVENTORY', 'KITCHEN', 'CASHIER']);

it('Cashier ditolak 403 saat GET /products/{id}/recipe karena tanpa recipes.view', function () {
    $this->actingAs($this->cashier)
        ->getJson("/api/v1/products/{$this->product->id}/recipe")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('menolak qty <= 0 dengan pesan SRS (AC2, TC-REC-002, FR-REC-001)', function (string $invalidQty) {
    $response = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => $invalidQty],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    $errors = $response->json('error.details');
    expect($errors)->toHaveKey('items.0.quantity')
        ->and($errors['items.0.quantity'][0])->toBe('Jumlah bahan harus lebih dari 0.');

    expect(Recipe::query()->count())->toBe(0);
})->with(['0', '0.0000', '-1', '-1.5']);

it('menolak qty lebih dari 4 desimal dengan 422 VALIDATION_ERROR', function () {
    $response = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '10.12345'],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    $errors = $response->json('error.details');
    expect($errors)->toHaveKey('items.0.quantity')
        ->and($errors['items.0.quantity'][0])->toBe('Jumlah maksimal 4 desimal.');
});

it('menolak bahan ganda dalam satu recipe dengan pesan SRS memuat nama bahan (AC2, TC-REC-002, FR-REC-001)', function () {
    $response = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '18'],
                ['ingredient_id' => $this->kopi->id, 'quantity' => '5'],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    $errors = $response->json('error.details');
    expect($errors)->toHaveKey('items.1.ingredient_id')
        ->and($errors['items.1.ingredient_id'][0])->toBe('Bahan Biji Kopi Arabika sudah ada di recipe.');

    expect(Recipe::query()->count())->toBe(0);
});

it('menolak recipe kosong dengan pesan SRS (AC2, TC-REC-002, FR-REC-001)', function (array $payload) {
    $response = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    $errors = $response->json('error.details');
    expect($errors)->toHaveKey('items')
        ->and($errors['items'][0])->toBe('Recipe minimal memiliki satu bahan.');
})->with([
    'items kosong' => [['items' => []]],
    'tanpa items' => [[]],
]);

it('menolak ingredient dari business lain dan ingredient soft-deleted', function () {
    $otherBusiness = rbacSeededBusiness();
    $foreignIngredient = Ingredient::factory()->for($otherBusiness)->create([
        'sku' => 'FOREIGN-ING',
        'name' => 'Rahasia Tenant Lain',
        'base_unit_id' => $this->gram->id,
    ]);

    $deletedIngredient = Ingredient::factory()->for($this->business)->create([
        'sku' => 'DEL-ING',
        'name' => 'Bahan Terhapus',
        'base_unit_id' => $this->gram->id,
    ]);
    $deletedIngredient->delete();

    // Ingredient tenant lain (termasuk jika diduplikasi, tidak membocorkan nama)
    $foreignResp = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $foreignIngredient->id, 'quantity' => '10'],
                ['ingredient_id' => $foreignIngredient->id, 'quantity' => '10'],
            ],
        ])
        ->assertUnprocessable();

    expect($foreignResp->json('error.details')['items.0.ingredient_id'][0])->toBe('Bahan tidak ditemukan.')
        ->and((string) json_encode($foreignResp->json()))->not->toContain('Rahasia Tenant Lain');

    // Ingredient soft-deleted
    $delResp = $this->actingAs($this->manager)
        ->putJson("/api/v1/products/{$this->product->id}/recipe", [
            'items' => [
                ['ingredient_id' => $deletedIngredient->id, 'quantity' => '10'],
            ],
        ])
        ->assertUnprocessable();

    expect($delResp->json('error.details')['items.0.ingredient_id'][0])->toBe('Bahan tidak ditemukan.');
});

it('produk milik business lain mengembalikan 404 NOT_FOUND (isolasi tenant)', function () {
    $otherBusiness = rbacSeededBusiness();
    $otherProduct = Product::factory()->create(['business_id' => $otherBusiness->id]);

    $this->actingAs($this->owner)
        ->getJson("/api/v1/products/{$otherProduct->id}/recipe")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $this->actingAs($this->owner)
        ->putJson("/api/v1/products/{$otherProduct->id}/recipe", [
            'items' => [
                ['ingredient_id' => $this->kopi->id, 'quantity' => '10'],
            ],
        ])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');
});

it('request tanpa autentikasi mengembalikan 401 UNAUTHENTICATED', function () {
    $this->getJson("/api/v1/products/{$this->product->id}/recipe")
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    $this->putJson("/api/v1/products/{$this->product->id}/recipe", [
        'items' => [
            ['ingredient_id' => $this->kopi->id, 'quantity' => '10'],
        ],
    ])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});
