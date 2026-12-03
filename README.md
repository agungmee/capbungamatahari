# Cap Bunga Matahari — toko bahan dapur (demo data dummy)

Toko online bumbu & bahan dapur: saus & dressing, minyak, cuka, dan bumbu masak
instant — katalog, keranjang, checkout, pembayaran, pesanan, dan panel admin.

| Bagian | Isi |
|---|---|
| `backend/` | Laravel 12 API ( Sanctum, PostgreSQL ) — sumber kebenaran data & bisnis |
| `storefront/` | Nuxt (Vue 3) SSR — mobile-first, toko untuk pelanggan |
| `admin/` | Vue 3 + Vite + Tailwind — panel admin (12 modul) |
| `packages/shared/` | Tipe TypeScript, format `Rp`, design token CSS dipakai kedua frontend |
| `docs/` | Kontrak API, ADR, runbook deploy |
| `infra/` | Docker Compose, Nginx, Dockerfile PHP, template CI/CD |

## Menjalankan secara lokal

Prasyarat: PHP 8.4+ dengan `pdo_pgsql`, Composer 2, Node 20+, PostgreSQL berjalan.

```bash
# 1. Database (sekali)
psql -U postgres -c "CREATE ROLE cbm LOGIN PASSWORD 'cbm' CREATEDB;"
psql -U postgres -c "CREATE DATABASE cbm OWNER cbm;"

# 2. Backend — API di http://localhost:8000/api/v1
cd backend
composer install
cp .env.example .env          # kredensial DB sudah mengarah ke cbm
php artisan key:generate
php artisan migrate --seed    # 30 produk, 21 pesanan, 7 kategori unggulan, banner, voucher
php artisan storage:link
php artisan serve --port=8000

# (opsional, untuk notifikasi & auto-release stok)
php artisan queue:work
php artisan schedule:work     # menjalankan orders:release-expired tiap menit

# 3. Storefront — toko di http://localhost:3000
cd storefront
npm install
npm run dev

# 4. Admin — panel di http://localhost:5173
cd admin
npm install
npm run dev
```

### Kredensial contoh

| Peran | Email | Sandi |
|---|---|---|
| Super Admin | `super_admin@cbm.example` | `password` |
| Admin Toko | `admin@cbm.example` | `password` |
| Staf Gudang | `gudang@cbm.example` | `password` |
| Customer Service | `cs@cbm.example` | `password` |
| Pelanggan | `siti.rahayu@example.com` | `password` |

OTP WhatsApp di lingkungan lokal dikirim ke log Laravel dan dikembalikan di
field `dev_otp` (hanya `APP_ENV=local`).

### Voucher contoh

`HEMAT10` (10%, min. Rp 100.000), `ONGKIRGRATIS` (gratis ongkir, min. Rp 150.000),
`BARU15` (Rp 15.000, min. Rp 80.000).

### Membayar di lingkungan lokal

Gateway diset `manual`. Di halaman instruksi pembayaran ada tombol
**Simulasi pembayaran (demo)** yang menandai pesanan `dibayar` (aktif non-production).

## Struktur & kontrak

`docs/api/contract.md` mengikat bentuk JSON antara backend, storefront, dan admin.
Ganti kontrak = perbarui ketiganya.

Konvensi penting:

- Envelope respons `{ data, meta, errors }`.
- Mata uang selalu `Rp 14.000` — gunakan `formatRupiah` dari `@cbm/shared`.
- Keranjang tamu memakai header `X-Cart-Token`; setelah login, `POST /cart/merge`.
- Semua token (pelanggan & admin) disimpan di `localStorage` dan dikirim sebagai
  `Authorization: Bearer`.

## Layanan eksternal (driver)

Lokal berjalan tanpa akun pihak ketiga. Semua dibungkus driver yang dipilih lewat env
(`docs/adr/0003-service-drivers.md`):

| Layanan | Lokal | Produksi |
|---|---|---|
| Cache/queue/session | `database` | `redis` |
| Ongkir | `flat` (tarif di `shipping_rates`) | `rajaongkir` |
| OTP WhatsApp | `log` (+ `dev_otp`) | `whatsapp` (Cloud API) |
| Pembayaran | `manual` (+ simulate-payment) | `midtrans` |

Isi env yang sesuai, lalu ganti default driver di config — tanpa mengubah kode bisnis.

## Deploy

Cap Bunga Matahari ter-deploy di `https://capbungamatahari.com` (VPS Ubuntu, semua data dummy).
Runbook operasional — peta server, alur rsync, konfigurasi Nginx, pm2, dan daftar
masalah yang pernah terjadi — ada di [`docs/DEPLOY.md`](docs/DEPLOY.md).

Ringkasnya: backend dilayani PHP-FPM, storefront Nuxt SSR lewat pm2 (`127.0.0.1:3050`),
admin disajikan statis di `/admin`, semuanya dibalik satu vhost Nginx ber-`server_name`
IP tersebut. `infra/` berisi alternatif Docker Compose bila pindah ke VPS khusus.

## Pemeriksaan kesehatan

```bash
cd backend && php artisan test      # 92 test
cd storefront && npm run build
cd admin && npm run build
```

## Hal yang perlu aset dari klien

Belum tersedia di repo ini dan wajib diganti sebelum rilis:

- Logo SVG resmi (sekarang memakai wordmark sementara).
- Foto produk asli (sekarang placeholder SVG otomatis).
- Teks halaman Tentang, Retur, FAQ.
- Nomor WhatsApp bisnis, rekening bank, jadwal promo, kode voucher awal.
