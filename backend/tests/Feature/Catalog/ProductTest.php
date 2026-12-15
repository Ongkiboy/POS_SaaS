<?php

use App\Modules\Catalog\Category\Models\Category;
use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Platform\Audit\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->disk = (string) config('filesystems.default');
    Storage::fake($this->disk);

    $this->business = rbacSeededBusiness();
    $this->owner = rbacUserWithRole($this->business, 'OWNER');
    $this->url = '/api/v1/products';
    $this->category = Category::factory()->create(['business_id' => $this->business->id]);
});

/** @param  array<string, mixed>  $attrs */
function prodApiProduct(int $businessId, array $attrs = []): Product
{
    return Product::factory()->create(['business_id' => $businessId] + $attrs);
}

/** @param  TestResponse<JsonResponse>  $response */
function prodApiBody(TestResponse $response): string
{
    return (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function prodApiPayload(int $categoryId, array $overrides = []): array
{
    return $overrides + [
        'category_id' => $categoryId,
        'sku' => 'SKU-001',
        'name' => 'Es Teh',
        'selling_price' => 8000,
        'status' => 'ACTIVE',
    ];
}

it('OWNER dan CASHIER melihat daftar produk', function () {
    prodApiProduct($this->business->id, ['name' => 'B']);
    prodApiProduct($this->business->id, ['name' => 'A']);
    $cashier = rbacUserWithRole($this->business, 'CASHIER');

    $this->actingAs($this->owner)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('data.0.name', 'A');
    $this->actingAs($cashier)->getJson($this->url)->assertOk();
});

it('OWNER membuat produk tanpa field HPP di respons', function () {
    $this->actingAs($this->owner)
        ->postJson($this->url, prodApiPayload($this->category->id))
        ->assertCreated()
        ->assertJsonPath('data.sku', 'SKU-001')
        ->assertJsonPath('data.selling_price', 8000)
        ->assertJsonMissingPath('data.cost_price')
        ->assertJsonMissingPath('data.hpp');

    $this->assertDatabaseHas('products', ['sku' => 'SKU-001', 'business_id' => $this->business->id]);
});

it('membuat produk dengan gambar valid menyimpan file ke disk default', function () {
    $response = $this->actingAs($this->owner)->post(
        $this->url,
        prodApiPayload($this->category->id, ['image' => UploadedFile::fake()->image('es-teh.jpg')]),
        ['Accept' => 'application/json'],
    )->assertCreated();

    $path = $response->json('data.image_path');

    expect($path)->toBeString();
    Storage::disk($this->disk)->assertExists($path);
});

it('menolak SKU ganda di business yang sama (422)', function () {
    prodApiProduct($this->business->id, ['sku' => 'SKU-001']);

    $response = $this->actingAs($this->owner)
        ->postJson($this->url, prodApiPayload($this->category->id))
        ->assertUnprocessable();

    expect(prodApiBody($response))->toContain('SKU sudah digunakan.');
});

it('menolak harga negatif, non-bulat, atau bukan angka (422)', function (mixed $price) {
    $response = $this->actingAs($this->owner)
        ->postJson($this->url, prodApiPayload($this->category->id, ['selling_price' => $price]))
        ->assertUnprocessable();

    expect(prodApiBody($response))->toContain('Harga harus bilangan bulat ≥ 0.');
})->with([-1, 10.5, 'abc']);

it('menolak gambar lebih dari 2 MB (422)', function () {
    $response = $this->actingAs($this->owner)->post(
        $this->url,
        prodApiPayload($this->category->id, ['image' => UploadedFile::fake()->image('besar.jpg')->size(3000)]),
        ['Accept' => 'application/json'],
    )->assertUnprocessable();

    expect(prodApiBody($response))->toContain('Gambar maksimal 2 MB (jpg, png, webp).');
});

it('menolak format gambar salah (422)', function () {
    $response = $this->actingAs($this->owner)->post(
        $this->url,
        prodApiPayload($this->category->id, ['image' => UploadedFile::fake()->create('dok.pdf', 100, 'application/pdf')]),
        ['Accept' => 'application/json'],
    )->assertUnprocessable();

    expect(prodApiBody($response))->toContain('Gambar maksimal 2 MB (jpg, png, webp).');
});

it('menolak category dari business lain (422)', function () {
    $other = rbacSeededBusiness();
    $foreign = Category::factory()->create(['business_id' => $other->id]);

    $this->actingAs($this->owner)
        ->postJson($this->url, prodApiPayload($foreign->id))
        ->assertUnprocessable();
});

it('mengubah harga mencatat audit PRODUCT_PRICE_CHANGED', function () {
    $product = prodApiProduct($this->business->id, ['selling_price' => 18000]);

    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$product->id}", ['selling_price' => 20000])
        ->assertOk()
        ->assertJsonPath('data.selling_price', 20000);

    $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'PRODUCT_PRICE_CHANGED')->sole();

    expect($log->before_data)->toBe(['selling_price' => 18000])
        ->and($log->after_data)->toBe(['selling_price' => 20000])
        ->and($log->resource_id)->toBe($product->id);
});

it('mengubah field selain harga tidak mencatat audit harga', function () {
    $product = prodApiProduct($this->business->id);

    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$product->id}", ['name' => 'Nama Baru', 'status' => 'INACTIVE'])
        ->assertOk()
        ->assertJsonPath('data.status', 'INACTIVE');

    expect(AuditLog::query()->withoutGlobalScopes()->where('action', 'PRODUCT_PRICE_CHANGED')->count())->toBe(0);
});

it('mengganti gambar lewat POST dengan _method=PUT dan menghapus gambar lama', function () {
    $created = $this->actingAs($this->owner)->post(
        $this->url,
        prodApiPayload($this->category->id, ['image' => UploadedFile::fake()->image('lama.jpg')]),
        ['Accept' => 'application/json'],
    )->assertCreated();
    $oldPath = $created->json('data.image_path');
    $id = $created->json('data.id');

    $updated = $this->actingAs($this->owner)->post(
        "{$this->url}/{$id}",
        ['_method' => 'PUT', 'image' => UploadedFile::fake()->image('baru.png')],
        ['Accept' => 'application/json'],
    )->assertOk();

    $newPath = $updated->json('data.image_path');

    expect($newPath)->not->toBe($oldPath);
    Storage::disk($this->disk)->assertExists($newPath);
    Storage::disk($this->disk)->assertMissing($oldPath);
});

it('menghapus produk (soft delete)', function () {
    $product = prodApiProduct($this->business->id);

    $this->actingAs($this->owner)->deleteJson("{$this->url}/{$product->id}")->assertOk();

    $this->assertSoftDeleted('products', ['id' => $product->id]);
});

it('CASHIER tidak boleh membuat, mengubah, atau menghapus (403)', function () {
    $cashier = rbacUserWithRole($this->business, 'CASHIER');
    $product = prodApiProduct($this->business->id);

    $this->actingAs($cashier)->postJson($this->url, prodApiPayload($this->category->id))->assertForbidden();
    $this->actingAs($cashier)->putJson("{$this->url}/{$product->id}", ['name' => 'X'])->assertForbidden();
    $this->actingAs($cashier)->deleteJson("{$this->url}/{$product->id}")->assertForbidden();
});

it('produk business lain tidak bisa dilihat, diubah, atau dihapus (404)', function () {
    $other = rbacSeededBusiness();
    $foreign = prodApiProduct($other->id);

    $this->actingAs($this->owner)->getJson("{$this->url}/{$foreign->id}")->assertNotFound();
    $this->actingAs($this->owner)->putJson("{$this->url}/{$foreign->id}", ['name' => 'X'])->assertNotFound();
    $this->actingAs($this->owner)->deleteJson("{$this->url}/{$foreign->id}")->assertNotFound();
});

it('daftar tidak memuat produk business lain', function () {
    $other = rbacSeededBusiness();
    prodApiProduct($other->id);
    prodApiProduct($this->business->id);

    $this->actingAs($this->owner)->getJson($this->url)
        ->assertOk()
        ->assertJsonCount(1, 'data');
});
