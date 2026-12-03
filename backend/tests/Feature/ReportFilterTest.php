<?php

use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

/*
| Filter status bayar laporan: paid (default) | unpaid | all — baris
| laporan mengikuti lingkup terpilih; ringkasan paid/unpaid tetap utuh.
*/

function reportRange(): array
{
    return [
        'from' => now()->subDays(2)->toDateString(),
        'to' => now()->addDay()->toDateString(),
        'group_by' => 'day',
    ];
}

/** GET dengan query string sungguhan (getJson tidak mengirim $data sbg query utk GET). */
function reportGet(array $params)
{
    return getJson('/api/v1/admin/reports/sales?'.http_build_query($params));
}

it('menyaring baris laporan menurut status bayar', function () {
    $user = \App\Models\User::factory()->create(['role' => 'customer']);
    makeUserOrder('selesai', $user);        // lunas
    makeUserOrder('menunggu_pembayaran', $user); // belum bayar

    Sanctum::actingAs(\App\Models\User::factory()->create(['role' => 'super_admin']));

    // Default: hanya pesanan berbayar.
    $paid = reportGet(reportRange())->assertStatus(200);
    expect($paid->json('data.totals.orders'))->toBe(1)
        ->and($paid->json('data.summary.unpaid.orders'))->toBe(1);

    // Hanya belum dibayar: barisnya berasal dari pesanan menunggu bayar.
    $unpaid = reportGet(reportRange() + ['payment_status' => 'unpaid'])
        ->assertStatus(200);
    expect($unpaid->json('data.totals.orders'))->toBe(1)
        ->and($unpaid->json('data.totals.net'))->toBeGreaterThan(0);

    // Semua: lunas + menunggu bayar.
    $all = reportGet(reportRange() + ['payment_status' => 'all'])
        ->assertStatus(200);
    expect($all->json('data.totals.orders'))->toBe(2);

    // Nilai keduanya identik di "Semua" (lunas + belum bayar).
    expect($all->json('data.totals.net'))
        ->toBe($paid->json('data.totals.net') + $unpaid->json('data.totals.net'));
});
