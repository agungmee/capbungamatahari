<?php

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
| Rate limit OTP: maksimal 3 permintaan per 10 menit per nomor (PRD §9.7).
| Driver log (default lokal) menaruh kode di log; dev_otp hanya APP_ENV=local.
*/

it('allows up to 3 OTP requests per phone per 10 minutes then throttles', function () {
    $phone = '08123450001';

    foreach (range(1, 3) as $i) {
        $response = postJson('/api/v1/auth/otp/request', ['phone' => $phone]);
        $response->assertStatus(200)
            ->assertJsonPath('data.message', 'Kode OTP telah dikirim ke WhatsApp '.$phone.'.');
    }

    // Percobaan ke-4 kena throttle
    postJson('/api/v1/auth/otp/request', ['phone' => $phone])
        ->assertStatus(429);

    // Nomor lain tidak terdampak
    postJson('/api/v1/auth/otp/request', ['phone' => '08123450002'])
        ->assertStatus(200);
});

it('verifies an OTP and returns a token, rejecting a wrong code', function () {
    $phone = '08123450003';

    postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertStatus(200);

    // Kode diambil dari cache (driver log juga menyimpannya)
    $code = cache()->get('otp:'.preg_replace('/[^0-9]/', '', $phone));
    expect($code)->toBeString()->toHaveLength(6);

    // Kode salah → 422
    postJson('/api/v1/auth/otp/verify', ['phone' => $phone, 'code' => '000000'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['code']]);

    // Kode benar → token + user (verifier juga membuat akun baru)
    $response = postJson('/api/v1/auth/otp/verify', ['phone' => $phone, 'code' => $code]);
    $response->assertStatus(200)
        ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'phone', 'role']]])
        ->assertJsonPath('data.user.role', 'customer')
        ->assertJsonPath('data.user.phone', $phone);
});

it('rejects an invalid phone format for OTP with 422', function () {
    postJson('/api/v1/auth/otp/request', ['phone' => '5551234'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['phone']]);
});

it('registers and logs in with email/password', function () {
    $response = postJson('/api/v1/auth/register', [
        'username' => 'bundarina',
        'name' => 'Bunda Rina',
        'phone' => '081299998888',
        'email' => 'rina@example.com',
        'password' => 'rahasia123',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure(['data' => ['token', 'user']])
        ->assertJsonPath('data.user.role', 'customer');

    postJson('/api/v1/auth/login', [
        'identifier' => 'rina@example.com',
        'password' => 'rahasia123',
    ])->assertStatus(200)
        ->assertJsonStructure(['data' => ['token', 'user']]);

    postJson('/api/v1/auth/login', [
        'identifier' => 'rina@example.com',
        'password' => 'salah',
    ])->assertStatus(401);
});

it('allows login with username after registration', function () {
    postJson('/api/v1/auth/register', [
        'username' => 'bundalogin',
        'name' => 'Bunda Login',
        'phone' => '081299997777',
        'email' => 'login@example.com',
        'password' => 'rahasia123',
    ])->assertStatus(200);

    postJson('/api/v1/auth/login', [
        'identifier' => 'bundalogin',
        'password' => 'rahasia123',
    ])->assertStatus(200)
        ->assertJsonPath('data.user.username', 'bundalogin');
});
