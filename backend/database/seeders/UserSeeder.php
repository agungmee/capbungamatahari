<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Akun admin (super_admin, admin, gudang, cs) + 2 pelanggan contoh
 * dengan alamat (1 default + 1 cadangan). Wishlist & cart di-seed
 * terpisah setelah produk ada.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $staff = [
            ['name' => 'Rina Kusuma', 'email' => 'super_admin@cbm.example', 'phone' => '081200000001', 'role' => 'super_admin'],
            ['name' => 'Bagus Santoso', 'email' => 'admin@cbm.example', 'phone' => '081200000002', 'role' => 'admin'],
            ['name' => 'Wawan Setiawan', 'email' => 'gudang@cbm.example', 'phone' => '081200000003', 'role' => 'gudang'],
            ['name' => 'Nadia Putri', 'email' => 'cs@cbm.example', 'phone' => '081200000004', 'role' => 'cs'],
        ];

        foreach ($staff as $s) {
            User::updateOrCreate(
                ['email' => $s['email']],
                [
                    'name' => $s['name'],
                    'phone' => $s['phone'],
                    'password' => 'password',
                    'role' => $s['role'],
                    'email_verified_at' => now(),
                    'phone_verified_at' => now(),
                ]
            );
        }

        $customers = [
            [
                'name' => 'Siti Rahayu',
                'email' => 'siti.rahayu@example.com',
                'phone' => '081234567890',
                'addresses' => [
                    ['label' => 'Rumah', 'recipient' => 'Siti Rahayu', 'phone' => '081234567890', 'province' => 'DKI Jakarta', 'city' => 'Jakarta Selatan', 'district' => 'Mampang Prapatan', 'postal_code' => '12730', 'detail' => 'Jl. Kemang Raya No. 12, RT 03 / RW 06', 'is_default' => true],
                    ['label' => 'Kantor', 'recipient' => 'Siti Rahayu', 'phone' => '081234567890', 'province' => 'DKI Jakarta', 'city' => 'Jakarta Selatan', 'district' => 'Cilandak', 'postal_code' => '12430', 'detail' => 'Jl. TB Simatupang Kav. 22, Lantai 4', 'is_default' => false],
                ],
            ],
            [
                'name' => 'Dimas Pratama',
                'email' => 'dimas.pratama@example.com',
                'phone' => '081298765432',
                'addresses' => [
                    ['label' => 'Rumah', 'recipient' => 'Dimas Pratama', 'phone' => '081298765432', 'province' => 'Banten', 'city' => 'Tangerang', 'district' => 'Cikupa', 'postal_code' => '15710', 'detail' => 'Perum Bumi Indah Blok C-7, RT 01 / RW 12', 'is_default' => true],
                    ['label' => 'Rumah Mertua', 'recipient' => 'Sutrisno', 'phone' => '081298765432', 'province' => 'Jawa Barat', 'city' => 'Bekasi', 'district' => 'Bekasi Timur', 'postal_code' => '17112', 'detail' => 'Jl. Ahmad Yani No. 88, Kp. Pulo Gadung', 'is_default' => false],
                ],
            ],
        ];

        foreach ($customers as $c) {
            $user = User::updateOrCreate(
                ['email' => $c['email']],
                [
                    'name' => $c['name'],
                    'phone' => $c['phone'],
                    'password' => 'password',
                    'role' => User::ROLE_CUSTOMER,
                    'email_verified_at' => now(),
                    'phone_verified_at' => now(),
                ]
            );

            foreach ($c['addresses'] as $a) {
                $user->addresses()->updateOrCreate(
                    ['label' => $a['label']],
                    $a
                );
            }
        }
    }
}
