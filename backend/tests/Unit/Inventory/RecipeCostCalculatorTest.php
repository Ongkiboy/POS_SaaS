<?php

use App\Modules\Catalog\Category\Models\Category;
use App\Modules\Catalog\Modifier\Models\ModifierGroup;
use App\Modules\Catalog\Modifier\Models\ModifierOption;
use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Inventory\Ingredient\Models\Ingredient;
use App\Modules\Inventory\Ingredient\Models\Unit;
use App\Modules\Inventory\Recipe\Models\ModifierOptionRecipeItem;
use App\Modules\Inventory\Recipe\Models\Recipe;
use App\Modules\Inventory\Recipe\Models\RecipeItem;
use App\Modules\Inventory\Recipe\Services\RecipeCostCalculator;
use App\Modules\Platform\User\Models\User;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(UnitSeeder::class);
    $this->business = rbacSeededBusiness();
    $this->owner = rbacUserWithRole($this->business, 'OWNER');
    $this->gram = Unit::query()->where('code', 'g')->firstOrFail();
    $this->ml = Unit::query()->where('code', 'ml')->firstOrFail();
    $this->category = Category::factory()->create(['business_id' => $this->business->id]);
    $this->product = Product::factory()->create([
        'business_id' => $this->business->id,
        'category_id' => $this->category->id,
        'selling_price' => 25000,
    ]);
    $this->calculator = new RecipeCostCalculator;
});

it('produk tanpa recipe memiliki HPP 0 dan penanda noRecipe (AC1, TC-REC-003, FR-REC-003)', function () {
    $result = $this->calculator->calculateForProduct($this->product);

    expect($result->hpp)->toBe(0)
        ->and($result->productHpp)->toBe(0)
        ->and($result->modifierHpp)->toBe(0)
        ->and($result->hasRecipe)->toBeFalse()
        ->and($result->noRecipe)->toBeTrue()
        ->and($result->recipeId)->toBeNull()
        ->and($result->recipeVersion)->toBeNull()
        ->and($this->calculator->calculateForRecipe(null))->toBe(0);
});

it('produk hanya punya recipe nonaktif dianggap tidak punya recipe dengan HPP 0 dan noRecipe true (TC-REC-003)', function () {
    $kopi = Ingredient::factory()->for($this->business)->create([
        'base_unit_id' => $this->gram->id,
        'last_cost' => '300.0000',
    ]);

    $inactiveRecipe = Recipe::query()->create([
        'business_id' => $this->business->id,
        'product_id' => $this->product->id,
        'version' => 1,
        'is_active' => false,
        'created_by' => $this->owner->id,
    ]);

    RecipeItem::query()->create([
        'business_id' => $this->business->id,
        'recipe_id' => $inactiveRecipe->id,
        'ingredient_id' => $kopi->id,
        'quantity' => '18.0000',
    ]);

    $result = $this->calculator->calculateForProduct($this->product);

    expect($result->hpp)->toBe(0)
        ->and($result->hasRecipe)->toBeFalse()
        ->and($result->noRecipe)->toBeTrue();
});

it('menghitung HPP qty * last_cost dengan pembulatan half-up tanpa distorsi float (TC-REC-003, FR-REC-003)', function (
    string $qty1,
    string $cost1,
    string $qty2,
    string $cost2,
    int $expectedHpp,
) {
    $ing1 = Ingredient::factory()->for($this->business)->create([
        'sku' => 'HPP-ING-1',
        'base_unit_id' => $this->gram->id,
        'last_cost' => $cost1,
    ]);

    $ing2 = Ingredient::factory()->for($this->business)->create([
        'sku' => 'HPP-ING-2',
        'base_unit_id' => $this->ml->id,
        'last_cost' => $cost2,
    ]);

    $recipe = Recipe::query()->create([
        'business_id' => $this->business->id,
        'product_id' => $this->product->id,
        'version' => 1,
        'is_active' => true,
        'created_by' => $this->owner->id,
    ]);

    RecipeItem::query()->create([
        'business_id' => $this->business->id,
        'recipe_id' => $recipe->id,
        'ingredient_id' => $ing1->id,
        'quantity' => $qty1,
    ]);

    RecipeItem::query()->create([
        'business_id' => $this->business->id,
        'recipe_id' => $recipe->id,
        'ingredient_id' => $ing2->id,
        'quantity' => $qty2,
    ]);

    $result = $this->calculator->calculateForProduct($this->product);

    expect($result->hpp)->toBe($expectedHpp)
        ->and($result->productHpp)->toBe($expectedHpp)
        ->and($result->hasRecipe)->toBeTrue()
        ->and($result->noRecipe)->toBeFalse()
        ->and($result->recipeId)->toBe($recipe->id)
        ->and($result->recipeVersion)->toBe(1);
})->with([
    'tepat bulat' => ['18.0000', '250.0000', '150.0000', '20.0000', 7500],
    'tepat .5 dibulatkan ke atas (half-up)' => ['1.0000', '12.5000', '0.5000', '0.0000', 13],
    'tepat .4999 dibulatkan ke bawah' => ['1.0000', '12.4999', '1.0000', '0.0000', 12],
    'agregasi dua baris pecahan (.25 + .25 = .5 -> 1)' => ['0.2500', '1.0000', '0.2500', '1.0000', 1],
    'presisi 4 desimal tanpa float' => ['0.1250', '100.4000', '0.5000', '25.1000', 25], // 12.55 + 12.55 = 25.10 -> 25
    'presisi 4 desimal half-up batas .5' => ['0.3333', '15.0000', '0.1667', '15.0000', 8], // 4.9995 + 2.5005 = 7.5000 -> 8
]);

it('memakai recipe aktif terbaru saat ada versi lama nonaktif dan menghitung ulang saat last_cost berubah', function () {
    $kopi = Ingredient::factory()->for($this->business)->create([
        'base_unit_id' => $this->gram->id,
        'last_cost' => '250.0000',
    ]);

    $v1 = Recipe::query()->create([
        'business_id' => $this->business->id,
        'product_id' => $this->product->id,
        'version' => 1,
        'is_active' => false,
        'created_by' => $this->owner->id,
    ]);
    RecipeItem::query()->create([
        'business_id' => $this->business->id,
        'recipe_id' => $v1->id,
        'ingredient_id' => $kopi->id,
        'quantity' => '18.0000',
    ]);

    $v2 = Recipe::query()->create([
        'business_id' => $this->business->id,
        'product_id' => $this->product->id,
        'version' => 2,
        'is_active' => true,
        'created_by' => $this->owner->id,
    ]);
    RecipeItem::query()->create([
        'business_id' => $this->business->id,
        'recipe_id' => $v2->id,
        'ingredient_id' => $kopi->id,
        'quantity' => '20.0000',
    ]);

    expect($this->calculator->calculateForProduct($this->product)->hpp)->toBe(5000);

    // Perubahan last_cost bahan langsung memengaruhi kalkulasi HPP berikutnya (BR-014, tanpa cost_price di products)
    $kopi->update(['last_cost' => '300.0000']);

    expect($this->calculator->calculateForProduct($this->product)->hpp)->toBe(6000)
        ->and(Schema::hasColumn('products', 'cost_price'))->toBeFalse();
});

it('menghitung HPP modifier option terpilih dan menjumlahkan sebelum pembulatan half-up (FR-REC-003)', function () {
    $kopi = Ingredient::factory()->for($this->business)->create([
        'sku' => 'MOD-KOPI',
        'base_unit_id' => $this->gram->id,
        'last_cost' => '250.0000',
    ]);
    $sirup = Ingredient::factory()->for($this->business)->create([
        'sku' => 'MOD-SIRUP',
        'base_unit_id' => $this->ml->id,
        'last_cost' => '55.0000',
    ]);

    $recipe = Recipe::query()->create([
        'business_id' => $this->business->id,
        'product_id' => $this->product->id,
        'version' => 1,
        'is_active' => true,
        'created_by' => $this->owner->id,
    ]);
    RecipeItem::query()->create([
        'business_id' => $this->business->id,
        'recipe_id' => $recipe->id,
        'ingredient_id' => $kopi->id,
        'quantity' => '18.0000', // 4500
    ]);

    $group = ModifierGroup::query()->create([
        'business_id' => $this->business->id,
        'name' => 'Tambahan',
        'selection_type' => 'MULTI',
        'is_required' => false,
        'min_select' => 0,
        'max_select' => 2,
        'status' => 'ACTIVE',
    ]);
    $extraShot = ModifierOption::query()->create([
        'business_id' => $this->business->id,
        'modifier_group_id' => $group->id,
        'name' => 'Extra Shot',
        'price_delta' => 5000,
        'status' => 'ACTIVE',
    ]);
    $extraSyrup = ModifierOption::query()->create([
        'business_id' => $this->business->id,
        'modifier_group_id' => $group->id,
        'name' => 'Extra Syrup',
        'price_delta' => 3000,
        'status' => 'ACTIVE',
    ]);

    ModifierOptionRecipeItem::query()->create([
        'business_id' => $this->business->id,
        'modifier_option_id' => $extraShot->id,
        'ingredient_id' => $kopi->id,
        'quantity' => '9.0000', // 2250
    ]);
    ModifierOptionRecipeItem::query()->create([
        'business_id' => $this->business->id,
        'modifier_option_id' => $extraSyrup->id,
        'ingredient_id' => $sirup->id,
        'quantity' => '10.5000', // 577.5
    ]);

    // Modifier dari business lain diabaikan (tenant isolation)
    $otherBusiness = rbacSeededBusiness();
    $otherUser = User::factory()->create(['business_id' => $otherBusiness->id]);
    $otherGroup = ModifierGroup::query()->create([
        'business_id' => $otherBusiness->id,
        'name' => 'Foreign',
        'selection_type' => 'SINGLE',
        'is_required' => false,
        'min_select' => 0,
        'max_select' => 1,
        'status' => 'ACTIVE',
    ]);
    $foreignOption = ModifierOption::query()->create([
        'business_id' => $otherBusiness->id,
        'modifier_group_id' => $otherGroup->id,
        'name' => 'Foreign Shot',
        'price_delta' => 1000,
        'status' => 'ACTIVE',
    ]);
    $foreignIng = Ingredient::factory()->for($otherBusiness)->create([
        'base_unit_id' => $this->gram->id,
        'last_cost' => '999.0000',
    ]);
    ModifierOptionRecipeItem::query()->create([
        'business_id' => $otherBusiness->id,
        'modifier_option_id' => $foreignOption->id,
        'ingredient_id' => $foreignIng->id,
        'quantity' => '50.0000',
    ]);

    // Product (4500) + Extra Shot (2250) + Extra Syrup (577.5) = 7327.5 -> half-up = 7328
    $result = $this->calculator->calculateForProduct(
        $this->product,
        [$extraShot->id, $extraSyrup->id, $foreignOption->id],
    );

    expect($result->productHpp)->toBe(4500)
        ->and($result->modifierHpp)->toBe(2828) // 2250 + 577.5 = 2827.5 -> 2828
        ->and($result->hpp)->toBe(7328)
        ->and($result->hasRecipe)->toBeTrue()
        ->and($result->noRecipe)->toBeFalse();
});
