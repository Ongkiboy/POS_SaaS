<?php

use App\Modules\Platform\Audit\Models\AuditLog;
use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Sales\Order\Models\Order;
use App\Modules\Shift\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->business = rbacSeededBusiness();
    $this->outlet = Outlet::factory()->for($this->business)->create(['code' => 'OUT1']);
    $this->owner = rbacUserWithRole($this->business, 'OWNER');
    $this->manager = rbacUserWithRole($this->business, 'MANAGER', [$this->outlet]);
    $this->url = '/api/v1/outlets';
});

/** Membuat order milik outlet tertentu (outlet dan kasir order mengikuti shift). */
function outletApiOrderFor(Outlet $outlet, int $cashierId): Order
{
    $shift = Shift::factory()->create([
        'business_id' => $outlet->business_id,
        'outlet_id' => $outlet->id,
        'cashier_id' => $cashierId,
    ]);

    return Order::factory()->create(['business_id' => $outlet->business_id, 'shift_id' => $shift->id]);
}

/** @param  TestResponse<JsonResponse>  $response */
function outletApiBody(TestResponse $response): string
{
    return (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE);
}

it('OWNER melihat semua outlet; Manager hanya outlet yang ia akses', function () {
    Outlet::factory()->for($this->business)->create(['code' => 'OUT2']);
    Outlet::factory()->for(rbacSeededBusiness())->create(['code' => 'ASING']);

    $this->actingAs($this->owner)->getJson($this->url)->assertOk()->assertJsonCount(2, 'data');
    $this->actingAs($this->manager)->getJson($this->url)->assertOk()->assertJsonCount(1, 'data');
});

it('OWNER membuat outlet dengan status default ACTIVE', function () {
    $this->actingAs($this->owner)
        ->postJson($this->url, ['code' => 'OUT2', 'name' => 'Cabang Dua', 'timezone' => 'Asia/Makassar'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'OUT2')
        ->assertJsonPath('data.status', 'ACTIVE')
        ->assertJsonPath('data.timezone', 'Asia/Makassar');

    $this->assertDatabaseHas('outlets', ['code' => 'OUT2', 'business_id' => $this->business->id]);
});

it('menolak kode ganda dengan pesan SRS (422), tapi boleh sama di business lain', function () {
    $response = $this->actingAs($this->owner)
        ->postJson($this->url, ['code' => 'OUT1', 'name' => 'Ganda'])
        ->assertUnprocessable();

    expect(outletApiBody($response))->toContain('Kode outlet sudah digunakan.');

    Outlet::factory()->for(rbacSeededBusiness())->create(['code' => 'ZZ9']);

    $this->actingAs($this->owner)
        ->postJson($this->url, ['code' => 'ZZ9', 'name' => 'Sama di business lain'])
        ->assertCreated();
});

it('menolak kode outlet lebih dari 6 karakter (422)', function () {
    $this->actingAs($this->owner)
        ->postJson($this->url, ['code' => 'ABCDEFG', 'name' => 'Terlalu panjang'])
        ->assertUnprocessable();
});

it('OWNER mengubah dan menonaktifkan outlet', function () {
    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}", ['name' => 'Nama Baru', 'status' => 'INACTIVE'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Nama Baru')
        ->assertJsonPath('data.status', 'INACTIVE')
        ->assertJsonPath('data.code', 'OUT1');
});

it('kode outlet boleh diubah selama belum ada order', function () {
    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}", ['code' => 'NEW1'])
        ->assertOk()
        ->assertJsonPath('data.code', 'NEW1');
});

it('mengirim kode yang sama dengan miliknya sendiri tidak dianggap ganda', function () {
    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}", ['code' => 'OUT1', 'name' => 'Sama'])
        ->assertOk();
});

it('menolak mengubah kode menjadi kode outlet lain di business yang sama (422)', function () {
    Outlet::factory()->for($this->business)->create(['code' => 'OUT2']);

    $response = $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}", ['code' => 'OUT2'])
        ->assertUnprocessable();

    expect(outletApiBody($response))->toContain('Kode outlet sudah digunakan.');
});

it('menolak mengubah kode outlet yang sudah punya order (422)', function () {
    outletApiOrderFor($this->outlet, $this->owner->id);

    $response = $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}", ['code' => 'NEW1'])
        ->assertUnprocessable();

    expect(outletApiBody($response))->toContain('Kode outlet tidak dapat diubah karena sudah ada transaksi.');
    $this->assertDatabaseHas('outlets', ['id' => $this->outlet->id, 'code' => 'OUT1']);
});

it('outlet yang sudah punya order tetap boleh diubah nama dan dinonaktifkan', function () {
    outletApiOrderFor($this->outlet, $this->owner->id);

    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}", ['code' => 'OUT1', 'name' => 'Baru', 'status' => 'INACTIVE'])
        ->assertOk()
        ->assertJsonPath('data.status', 'INACTIVE')
        ->assertJsonPath('data.code', 'OUT1');
});

it('order di outlet lain tidak mengunci kode outlet ini', function () {
    $other = Outlet::factory()->for($this->business)->create(['code' => 'OUT2']);
    outletApiOrderFor($other, $this->owner->id);

    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}", ['code' => 'NEW1'])
        ->assertOk()
        ->assertJsonPath('data.code', 'NEW1');
});

it('MANAGER dan CASHIER tidak boleh membuat atau mengubah outlet (403)', function () {
    $cashier = rbacUserWithRole($this->business, 'CASHIER', [$this->outlet]);

    foreach ([$this->manager, $cashier] as $user) {
        $this->actingAs($user)->postJson($this->url, ['code' => 'X1', 'name' => 'X'])->assertForbidden();
        $this->actingAs($user)->putJson("{$this->url}/{$this->outlet->id}", ['name' => 'X'])->assertForbidden();
    }
});

it('OWNER dan Manager yang mengakses outlet dapat membaca pengaturan', function () {
    $this->actingAs($this->owner)->getJson("{$this->url}/{$this->outlet->id}/settings")
        ->assertOk()
        ->assertJsonPath('data.outlet_id', $this->outlet->id)
        ->assertJsonPath('data.rounding_increment', 100);

    $this->actingAs($this->manager)->getJson("{$this->url}/{$this->outlet->id}/settings")->assertOk();
});

it('Manager tidak boleh membaca pengaturan outlet yang tidak ia akses (403)', function () {
    $other = Outlet::factory()->for($this->business)->create(['code' => 'OUT2']);

    $this->actingAs($this->manager)->getJson("{$this->url}/{$other->id}/settings")->assertForbidden();
});

it('CASHIER tidak boleh membaca pengaturan (403)', function () {
    $cashier = rbacUserWithRole($this->business, 'CASHIER', [$this->outlet]);

    $this->actingAs($cashier)->getJson("{$this->url}/{$this->outlet->id}/settings")->assertForbidden();
});

it('Manager mengubah pajak, service, dan struk', function () {
    $this->actingAs($this->manager)
        ->putJson("{$this->url}/{$this->outlet->id}/settings", [
            'tax_rate' => 11, 'service_charge_rate' => 5.5,
            'receipt_header' => 'Kedai Kopi', 'receipt_footer' => 'Terima kasih',
        ])
        ->assertOk()
        ->assertJsonPath('data.tax_rate', '11.00')
        ->assertJsonPath('data.service_charge_rate', '5.50')
        ->assertJsonPath('data.receipt_header', 'Kedai Kopi');
});

it('Manager tidak boleh mengubah field khusus Owner (403)', function (string $field, mixed $value) {
    $this->actingAs($this->manager)
        ->putJson("{$this->url}/{$this->outlet->id}/settings", [$field => $value])
        ->assertForbidden();
})->with([
    ['rounding_increment', 500],
    ['allow_negative_stock', false],
    ['cashier_max_discount_percent', 20],
]);

it('Manager tidak boleh mengubah pengaturan outlet yang tidak ia akses (403)', function () {
    $other = Outlet::factory()->for($this->business)->create(['code' => 'OUT2']);

    $this->actingAs($this->manager)
        ->putJson("{$this->url}/{$other->id}/settings", ['tax_rate' => 10])
        ->assertForbidden();
});

it('OWNER mengubah rounding_increment, stok minus, dan batas diskon kasir', function () {
    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}/settings", [
            'rounding_increment' => 500, 'allow_negative_stock' => false, 'cashier_max_discount_percent' => 15,
        ])
        ->assertOk()
        ->assertJsonPath('data.rounding_increment', 500)
        ->assertJsonPath('data.allow_negative_stock', false)
        ->assertJsonPath('data.cashier_max_discount_percent', '15.00');
});

it('menolak rounding_increment di luar 0/100/500/1000 (422)', function () {
    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}/settings", ['rounding_increment' => 250])
        ->assertUnprocessable();
});

it('menolak tarif di luar 0 sampai 100 atau bukan angka (422)', function (mixed $value) {
    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}/settings", ['tax_rate' => $value])
        ->assertUnprocessable();
})->with([101, -1, 'abc']);

it('perubahan setting tercatat audit SETTING_CHANGED before/after', function () {
    $this->actingAs($this->owner)
        ->putJson("{$this->url}/{$this->outlet->id}/settings", ['tax_rate' => 11, 'rounding_increment' => 500])
        ->assertOk();

    $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'SETTING_CHANGED')->sole();

    expect($log->before_data)->toEqual(['tax_rate' => '0.00', 'rounding_increment' => 100])
        ->and($log->after_data)->toEqual(['tax_rate' => '11.00', 'rounding_increment' => 500])
        ->and($log->resource_id)->toBe($this->outlet->id);
});

it('mengubah teks struk atau mengirim nilai yang sama tidak mencatat audit', function () {
    $this->actingAs($this->manager)
        ->putJson("{$this->url}/{$this->outlet->id}/settings", ['receipt_footer' => 'Halo', 'tax_rate' => 0])
        ->assertOk();

    expect(AuditLog::query()->withoutGlobalScopes()->where('action', 'SETTING_CHANGED')->count())->toBe(0);
});

it('outlet business lain tidak ditemukan (404)', function () {
    $foreign = Outlet::factory()->for(rbacSeededBusiness())->create(['code' => 'ASING']);

    $this->actingAs($this->owner)->putJson("{$this->url}/{$foreign->id}", ['name' => 'X'])->assertNotFound();
    $this->actingAs($this->owner)->getJson("{$this->url}/{$foreign->id}/settings")->assertNotFound();
    $this->actingAs($this->owner)->putJson("{$this->url}/{$foreign->id}/settings", ['tax_rate' => 10])->assertNotFound();
});
