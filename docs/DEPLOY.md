# Deploy — capbungamatahari.com (VPS 43.157.203.115)

Catatan operasional untuk server produksi. Baca bersama `README.md` (jalankan lokal).

## Peta server

| Item | Nilai |
|---|---|
| Host | `ubuntu@43.157.203.115` (VPS Ubuntu 24.04, nama `VM-25-206-ubuntu`) |
| Key SSH | `~/.ssh/id_ed25519` (login passwordless) |
| Runtime | PHP 8.4.27 (FPM), Node 26.12.1, PostgreSQL 16.15, Redis 7.0.15, Nginx 1.24, pm2 7.1.1 |
| Direktori | `/var/www/capbungamatahari/{backend,storefront,admin}` |
| Database | PostgreSQL `cbm` (role `cbm`), log pm2 di `/var/log/capbungamatahari/` |
| Domain | `capbungamatahari.com` + `www` → A record `43.157.203.115` (TLS via certbot webroot) |

Server ini **bersama** — menjalankan aplikasi xtenindonesia (vhost `xtenindonesia.conf`,
storefront pm2 `xten-storefront` di port 3040) dan toko.menujusehatplus.com. Karena itu
vhost Cap Bunga Matahari **tidak memakai `default_server`** dan memakai
`server_name capbungamatahari.com www.capbungamatahari.com` eksplisit; storefront
Cap Bunga Matahari memakai port **3050** (3040 sudah terpakai xten).

## Port & proses

| Layanan | Port/proses | Catatan |
|---|---|---|
| API Laravel | (tanpa port) | dilayani pool PHP-FPM khusus `capbungamatahari` (`unix:/run/php/php8.4-fpm-capbungamatahari.sock`) via Nginx |
| Storefront Nuxt SSR | `127.0.0.1:3050` | pm2 `cbm-storefront`, cluster 2 instance |
| Queue notifikasi | pm2 `cbm-queue` | `queue:work`, Redis |
| Scheduler | pm2 `cbm-schedule` | `schedule:work` — melepas reserve stok order kedaluwarsa tiap menit |
| Admin | (statis) | `/var/www/capbungamatahari/admin/dist`, disajikan Nginx di `/admin` |

Port 3040 terpakai storefront xten; Cap Bunga Matahari memakai 3050.

## Alur deploy

```bash
# 1. Build lokal
cd admin   && VITE_BASE=/admin/ VITE_API_BASE=/api/v1 npm run build
cd ../storefront && npm run build
cd ../backend    && php artisan test        # 92 test

# 2. Unggah
#    public/storage WAJIB dikecualikan: symlink berisi path mesin lokal, dan
#    bila ikut ter-sync menimpa symlink server -> semua gambar 404.
#    storage/ & bootstrap/cache/ dikecualikan (milik www-data di server;
#    bootstrap/cache lokal membawa provider dev yang bikin 500 di produksi).
rsync -az --delete -e "ssh -i ~/.ssh/id_ed25519" \
  storefront/.output/ ubuntu@43.157.203.115:/var/www/capbungamatahari/storefront/.output/
rsync -az --delete -e "ssh -i ~/.ssh/id_ed25519" \
  admin/dist/ ubuntu@43.157.203.115:/var/www/capbungamatahari/admin/dist/
rsync -az --delete -e "ssh -i ~/.ssh/id_ed25519" \
  --exclude vendor/ --exclude .env --exclude public/storage \
  --exclude bootstrap/cache/ --exclude storage/ \
  backend/ ubuntu@43.157.203.115:/var/www/capbungamatahari/backend/

# 3. Server
ssh ubuntu@43.157.203.115
cd /var/www/capbungamatahari/backend && composer install --no-dev --optimize-autoloader
php artisan migrate --seed --force && php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
pm2 restart cbm-storefront cbm-queue cbm-schedule
```

> **Penting:** rsync storefront **tidak boleh** mengecualikan `node_modules` — Nitro
> menaruh dependensi runtime di `.output/server/node_modules`. Tanpa itu SSR gagal
> dengan `ERR_MODULE_NOT_FOUND: unhead`.
>
> **Penting:** definisi proses pm2 ada di `infra/ecosystem.production.cjs`. Di server
> salin sebagai `/var/www/capbungamatahari/ecosystem.config.js` lalu
> `pm2 start ecosystem.config.js && pm2 save`. Jangan `pm2 start` file `.cjs` itu
> langsung: pm2 tidak mengenalinya sebagai ecosystem dan menjalankannya sebagai
> skrip biasa (proses bernama `ecosystem.production`, storefront 502).
>
> **Penting:** `pm2 restart cbm-storefront` **wajib** setiap deploy storefront —
> Nitro menyimpan manifest chunk di memori; tanpa restart ia meminta file yang sudah
> terhapus rsync (gejala: 500 "Cannot find module .../chunks/build/..." atau aset
> `_nuxt/*.js` ERR_ABORTED).

## Nginx

Konfigurasi: `/etc/nginx/sites-available/capbungamatahari` (disimpan di repo
`infra/nginx-capbungamatahari.conf`). Rute:

- `/api/*` → Laravel (`try_files` → `/index.php`)
- `/storage/*` → gambar produk/banner
- `/admin/*` → SPA statis, fallback `index.html` untuk deep-link
- `/*` → proxy ke Nuxt `127.0.0.1:3050`

Aturan wajib sebelum `reload`:

```bash
sudo nginx -t          # HARUS "test is successful" — validasi 38 vhost lain juga
sudo systemctl reload nginx
```

`location ~ \.php$` harus di **level server**, bukan bersarang di `location /api/`.
Jika bersarang, internal redirect `try_files → /index.php` tidak match (tidak diawali
`/api/`) dan request jatuh ke proxy Nuxt — seluruh API membalas 404.

## TLS

Let's Encrypt via **webroot** (bukan `--nginx`) agar certbot tidak mengedit vhost.
Webroot `/var/www/certbot-capbungamatahari` dilayani di blok port 80 vhost — syarat perpanjangan
otomatis:

```bash
sudo mkdir -p /var/www/certbot-capbungamatahari
sudo certbot certonly --webroot -w /var/www/certbot-capbungamatahari \
  -d capbungamatahari.com -d www.capbungamatahari.com --keep-until-expiring
```

Perpanjangan otomatis via timer `certbot.timer`; setelah renewal, reload nginx:
`sudo systemctl reload nginx`.

## Konfigurasi produksi

`.env` di server (tidak ada di repo):

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://capbungamatahari.com`
- `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`
- `CORS_ALLOWED_ORIGINS=https://capbungamatahari.com,https://www.capbungamatahari.com`
- `PAYMENT_GATEWAY=manual` (demo; tanpa gateway eksternal — ganti ke `mayar`
  + isi `MAYAR_API_KEY`/`MAYAR_WEB_TOKEN`, atau `midtrans` + `MIDTRANS_*`, bila
  siap pakai gateway sungguhan, lihat ADR-0005)
- `SHIPPING_DRIVER=flat` (tarif di `shipping_rates`; ganti ke `biteship` +
  isi `BITE_API_TOKEN` bila akun Biteship aktif — prasyarat: saldo cukup dan
  **Alamat Toko lengkap di Pengaturan**, khususnya `store_latitude`
  & `store_longitude` sebagai asal pengiriman. Tanpa itu driver melewatkan
  dirinya sendiri dan memakai tarif flat lokal (catatannya di
  `storage/logs/laravel.log` → `biteship.rates_skip`).
- `OTP_DRIVER=log` (demo; kode OTP masuk log — ganti ke `whatsapp` +
  isi `WHATSAPP_TOKEN`/`WHATSAPP_PHONE_NUMBER_ID` bila pakai Cloud API sungguhan)

Gateway pembayaran manual: instruksi transfer bank + tombol simulasi mati di
`APP_ENV=production` (dicek di server, bukan di env). Driver eksternal lain
**belum aktif** (lihat `docs/adr/0003`).

> **Kepemilikan file:** FPM jalan sebagai `www-data`, jadi `storage/` dan
> `bootstrap/cache/` harus milik `www-data` — kalau bukan, monolog gagal
> menulis dan setiap error 500 hilang tanpa jejak (gejala: "500 tanpa log").
> Perbaiki: `sudo chown -R www-data:www-data storage bootstrap/cache`.
> **Terulang tiap kali `php artisan ...` dijalankan sebagai `ubuntu`**
> (config:cache, tinker) — file `laravel.log` bisa tercipta ulang milik
> `ubuntu` lalu semua jalur yang menulis log meledak 500. Cek rutin:
> `ls -l storage/logs/laravel.log` → harus `www-data`.
> rsync berjalan sebagai `ubuntu`, jadi `storage/` dan `bootstrap/cache/`
> **dikecualikan** dari sinkronisasi (lihat alur deploy di atas) —
> `bootstrap/cache` lokal berisi daftar provider **dev** (mis. `laravel/pail`)
> yang bikin `Class ... not found` di produksi, dan `storage/` berisi data
> runtime yang hanya hidup di server.
>
> **`.env` harus terbaca `www-data`** (mis. `ubuntu:www-data` mode `640`).
> Bila tidak, tiap request **web** gagal memuat `.env` sehingga seluruh
> konfigurasi jatuh ke default Laravel: `CACHE_STORE` → `database` dan
> `DB_CONNECTION` → `sqlite`. Gejalanya 500 hanya di jalur HTTP (CLI/artisan
> tetap 200 karena berjalan sebagai `ubuntu`) dengan log
> `SQLiteDatabaseDoesNotExistException` pada query `"cache"`
> (`.../database/database.sqlite`). Perbaiki:
> `sudo chgrp www-data .env && sudo chmod 640 .env`.
> CLI (`php artisan ...` sebagai `ubuntu`) menyembunyikan masalah ini —
> selalu uji lewat HTTP: `curl -sk https://<domain>/api/v1/categories`.
> Jangan `chmod 644` bila ada user lokal lain (password DB ikut terbaca).

`simulate-payment` otomatis mati saat `APP_ENV=production` (dicek di server, bukan di env).

### Webhook tracking Biteship

URL endpoint: `POST /api/v1/webhooks/biteship/{secret}` — secret = 32 karakter
pertama `sha256(BITE_API_TOKEN)` (Biteship tidak mengirim signature; pola
sama dengan Mayar). Cetak URL lengkap: `php artisan biteship:webhook-url`.
Pendaftaran ke Biteship **hanya via dashboard**
(https://dashboard.biteship.com/integrations → Pengaturan → Tambah Webhook,
pilih event `order.status`, `order.waybill_id`, `order.price`).

Pemrosesan: `courier_waybill_id` dicocokkan ke `shipments.tracking_number`;
status Biteship dipetakan (`confirmed/allocated` → menunggu, `picked` →
dikirim, `delivered` → diterima + pesanan `selesai`, `rejected/returned/
cancelled/disposed` → terkendala). Waybill tidak dikenal di-acknowledge
`200 {matched: false}` tanpa efek; idempoten (update sama = no-op).

## Admin

`https://capbungamatahari.com/admin` — disajikan di path. Build memakai
`VITE_BASE=/admin/` agar aset merujuk `/admin/assets/`.

Kredensial seed: `super_admin@cbm.example` / `password` (juga `admin@`, `gudang@`,
`cs@`). Ini demo berisi data dummy — ganti bila dipakai sungguhan.

## Pemeriksaan kesehatan

```bash
B=https://capbungamatahari.com
curl -sS "$B/api/v1/home" | head -c 200
curl -sS -o /dev/null -w "%{http_code}\n" "$B/"                                    # 200
curl -sS "$B/sitemap.xml" | grep -c "<loc>"        # 39 URL (28 produk aktif + 4 kategori + 7 statis; 2 draft tak diindeks)
ssh ubuntu@43.157.203.115 "pm2 list | grep cbm"
```

## Mengganti katalog produk (impor marketplace)

Katalog bisa diganti penuh dari export TikTok Shop Seller Center (6 file XLSX di
satu folder). Perintah ini mengunduh semua gambar dan membangun produk, varian,
berat per varian, serta foto per varian:

```bash
php artisan marketplace:import /path/ke/folder-export --dry-run   # ringkasan dulu
php artisan marketplace:import /path/ke/folder-export             # eksekusi
```

Di produksi, salin dulu 6 file XLSX ke server (kecil, ~230 KB) lalu jalankan di sana
— lebih hemat daripada mengunggah ±97 MB gambar:

```bash
scp ~/Downloads/cbm-export/*.xlsx ubuntu@43.157.203.115:/tmp/cbm-import/
ssh ubuntu@43.157.203.115 "cd /var/www/capbungamatahari/backend && php artisan marketplace:import /tmp/cbm-import"
```

Perintah ini **mengganti seluruh katalog** (produk, varian, gambar) tetapi tidak
menyentuh pesanan, pembayaran, atau pelanggan — pesanan lama tetap memakai
snapshot. Catatan teknis:

- `Product` memakai SoftDeletes, jadi pembersihan memakai DELETE tingkat database
  (bukan `Model::delete()`) agar baris varian/gambar lama benar-benar hilang.
- Berat per varian ada di `product_variants.weight_gram`; ongkir memakainya dengan
  fallback ke `products.weight_gram`.
- `product_images.variant_id` menandai foto khusus varian; galeri produk memakai
  `variant_id` NULL. Kartu produk & snapshot pesanan selalu memakai galeri.
- Setelah impor di server, pastikan `public/storage` menunjuk path server:
  `php artisan storage:link` (lihat catatan rsync di atas).

## Izin tulis storage (wajib setelah deploy)

PHP-FPM berjalan sebagai `www-data`, sedangkan deploy/rsync berjalan sebagai
`ubuntu`. Bila `storage` dan `bootstrap/cache` tidak dapat ditulis `www-data`,
**upload diam-diam gagal**: `storeAs()` mengembalikan false, record banner/produk
tertanam dengan path kosong, dan gambarnya tak tampil — sementara API tetap
membalas 201 seolah sukses.

```bash
cd /var/www/capbungamatahari/backend
sudo chown -R ubuntu:www-data storage bootstrap/cache
sudo chmod -R ug+rw storage bootstrap/cache
# setgid: direktori baru hasil rsync mewarisi grup www-data, bukan grup user
sudo find storage bootstrap/cache -type d -exec chmod g+s {} +
```

Tanda-tandanya: preview banner kosong di admin, `image_path` string kosong di
tabel `banners`, dan `sudo -u www-data touch storage/.../.wtest` → Permission denied.

Batas upload (video tutorial s/d 100 MB) diatur di **pool PHP-FPM khusus**
`/etc/php/8.4/fpm/pool.d/capbungamatahari.conf` (salinan `infra/php-fpm/capbungamatahari.conf`):
`upload_max_filesize = 100M`, `post_max_size = 110M` via `php_admin_value`. Pool `www`
bawaan dipakai situs lain dan dibatasi 16M oleh `conf.d/99-xten.ini` — **jangan**
ubah file itu untuk keperluan Cap Bunga Matahari. Nginx vhost: `client_max_body_size 110m`.
Setelah mengubah: `sudo /usr/sbin/php-fpm8.4 -t && sudo systemctl reload php8.4-fpm`,
`sudo nginx -t && sudo systemctl reload nginx`. Uji cepat tanpa login: POST 40 MB ke
`/api/v1/admin/tutorials` harus membalas **401**, bukan 413 / `POST data is too large`.

Tanda batas terlalu kecil: unggah video tutorial yang melebihi batas di admin menolak
dgn `The POST data is too large.` (dilempar middleware `ValidatePostSize`
Laravel ketika `CONTENT_LENGTH` melebihi `post_max_size`).

## Backup

`/usr/local/bin/cbm-backup.sh` (salinan `infra/backup/cbm-backup.sh`) dijalankan root
tiap hari 02:30 lewat `/etc/cron.d/capbungamatahari-backup`, log di
`/var/log/capbungamatahari/backup.log`. Hasil di `/var/backups/capbungamatahari/`
(mode 700, root):

- `db/cbm-*.dump` — `pg_dump -Fc` harian, disimpan 14 hari.
- `storage/storage-*.tar.gz` — `storage/app/public` tiap Minggu, 4 salinan terakhir
  (manual: `sudo cbm-backup.sh --with-storage`).

Pulihkan: `sudo -u postgres pg_restore -d cbm --clean --if-exists <file.dump>`.
Backup masih di VPS yang sama — tarik salinan berkala ke luar server, mis.
`rsync -az --rsync-path="sudo rsync" ubuntu@43.157.203.115:/var/backups/capbungamatahari/ ~/backup-cbm/`.

## APP_KEY

Harus 32 byte (`base64:` + 44 karakter). Kunci lama hanya 24 byte sehingga log berisi
`Unsupported cipher or incorrect key length`; diganti 2026-12-04 lewat
`php artisan key:generate --force`. `key:generate` menulis ulang `.env` milik
`ubuntu:ubuntu` — **selalu** kembalikan `sudo chgrp www-data .env && sudo chmod 640 .env`,
lalu `php artisan config:cache`.

## Masalah yang pernah terjadi

| Gejala | Penyebab | Perbaikan |
|---|---|---|
| API membalas 404 dari Nuxt (`"url": ".../index.php"`) | `location ~ \.php$` bersarang di `/api/` | Pindahkan ke level server |
| SSR gagal `ERR_MODULE_NOT_FOUND: unhead` | `node_modules` Nitro tidak ter-copy | Rsync tanpa exclude `node_modules` |
| `capbungamatahari.com` menampilkan situs lain | Tidak ada vhost dengan domain itu; request jatuh ke default | Tambah vhost `server_name` spesifik |
| Judul halaman generik, tanpa produk di HTML | Data diambil di `onMounted` (client-only) | Pindah ke `useAsyncData` (SSR) |
| Sitemap hanya 11 URL | `/search?q=''` mengembalikan 0; kategori anak tak ditelusuri | Union listing kategori + telusuri pohon |
| Semua gambar produk 404 setelah rsync backend | `public/storage` (symlink berisi path lokal) ikut ter-sync dan menimpa symlink server | Exclude `public/storage` dari rsync; bila terlanjur: `php artisan storage:link` |
| Impor katalog menyisakan produk/varian lama | `Product` memakai SoftDeletes — `Model::delete()` hanya menulis `deleted_at` | Pembersihan memakai `DB::table(...)->delete()` (tingkat database) |
