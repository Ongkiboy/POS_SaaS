<?php

use App\Modules\Catalog\Category\Models\Category;

beforeEach(function () {
    $this->business = rbacSeededBusiness();
    $this->owner = rbacUserWithRole($this->business, 'OWNER');
    $this->url = '/api/v1/categories';
});

/** @param  array<string, mixed>  $attrs */
function catApiCategory(int $businessId, array $attrs = []): Category
{
    return Category::factory()->create(['business_id' => $businessId] + $attrs);
}

it('OWNER melihat daftar kategori terurut sort_order', function () {
    catApiCategory($this->business->id, ['name' => 'B', 'sort_order' => 2]);
    catApiCategory($this->business->id, ['name' => 'A', 'sort_order' => 1]);

    $this->actingAs($this->owner)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('data.0.name', 'A');
});

it('CASHIER boleh melihat daftar kategori', function () {
    $cashier = rbacUserWithRole($this->business, 'CASHIER');

    $this->actingAs($cashier)->getJson($this->url)->assertOk();
});

it('OWNER membuat kategori', function () {
    $this->actingAs($this->owner)
        ->postJson($this->url, ['name' => 'Minuman', 'status' => 'ACTIVE'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Minuman')
        ->assertJsonPath('data.sort_order', 0);

    $this->assertDatabaseHas('categories', ['name' => 'Minuman', 'business_id' => $this->business->id]);
});

it('menolak nama ganda di business yang sama (422)', function () {
    catApiCategory($this->business->id, ['name' => 'Minuman']);

    $this->actingAs($this->owner)
        ->postJson($this->url, ['name' => 'Minuman', 'status' => 'ACTIVE'])
        ->assertUnprocessable();
});

it('menolak status di luar ACTIVE/INACTIVE (422)', function () {
    $this->actingAs($this->owner)
        ->postJson($this->url, ['name' => 'X', 'status' => 'active'])
        ->assertUnprocessable();
});

it('mengubah status dan sort order', function () {
    $category = catApiCategory($this->business->id);

    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$category->id}", ['status' => 'INACTIVE', 'sort_order' => 5])
        ->assertOk()
        ->assertJsonPath('data.status', 'INACTIVE')
        ->assertJsonPath('data.sort_order', 5);
});

it('menghapus kategori (soft delete)', function () {
    $category = catApiCategory($this->business->id);

    $this->actingAs($this->owner)->deleteJson("{$this->url}/{$category->id}")->assertOk();

    $this->assertSoftDeleted('categories', ['id' => $category->id]);
});

it('CASHIER tidak boleh membuat, mengubah, atau menghapus (403)', function () {
    $cashier = rbacUserWithRole($this->business, 'CASHIER');
    $category = catApiCategory($this->business->id);

    $this->actingAs($cashier)->postJson($this->url, ['name' => 'X', 'status' => 'ACTIVE'])->assertForbidden();
    $this->actingAs($cashier)->putJson("{$this->url}/{$category->id}", ['name' => 'Y'])->assertForbidden();
    $this->actingAs($cashier)->deleteJson("{$this->url}/{$category->id}")->assertForbidden();
});

it('kategori business lain tidak bisa diubah atau dihapus (404)', function () {
    $other = rbacSeededBusiness();
    $foreign = catApiCategory($other->id);

    $this->actingAs($this->owner)->putJson("{$this->url}/{$foreign->id}", ['name' => 'X'])->assertNotFound();
    $this->actingAs($this->owner)->deleteJson("{$this->url}/{$foreign->id}")->assertNotFound();
});

it('daftar tidak memuat kategori business lain', function () {
    $other = rbacSeededBusiness();
    catApiCategory($other->id, ['name' => 'Asing']);
    catApiCategory($this->business->id, ['name' => 'Milik sendiri']);

    $this->actingAs($this->owner)->getJson($this->url)
        ->assertOk()
        ->assertJsonCount(1, 'data');
});
