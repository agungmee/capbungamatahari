# Kontrak API — Cap Bunga Matahari

Kontrak ini mengikat **backend**, **storefront**, dan **admin**. Semua pihak WAJIB mengikuti
bentuk respons di sini. PRD asli (dokumen historis proyek sebelumnya) tetap tersimpan di `docs/`
sebagai referensi.

## Konvensi umum

- Base URL lokal: `http://localhost:8000/api/v1`. Storefront: env `NUXT_PUBLIC_API_BASE`. Admin: env `VITE_API_BASE`.
- Semua respons memakai envelope:
  ```json
  { "data": ..., "meta": { ... }, "errors": { "field": ["pesan"] } }
  ```
  Sukses: `data` (+ `meta` untuk pagination/list). Gagal validasi: HTTP 422 + `errors`.
  Gagal lain: HTTP 401/403/404/409 + `errors.message`.
- Autentikasi pelanggan/admin: `Authorization: Bearer <token>` (Sanctum).
- Keranjang tamu: header `X-Cart-Token: <uuid>` (disimpan client di localStorage). Server membuat cart
  baru bila token belum dikenal. Setelah login, client memanggil `POST /cart/merge`.
- Mata uang IDR integer (rupiah penuh), format selalu `Rp 14.000` (titik pemisah ribuan) —
  fungsi `formatRupiah` ada di `@cbm/shared`.
- Pagination `?page=&per_page=`; `meta` pagination:
  `{ "current_page": 1, "last_page": 5, "per_page": 20, "total": 93 }`.
- Semua endpoint katalog di-cache backend (database/file cache), invalidasi saat produk berubah.

## Enum bersama

```
Product.status:      draft | aktif | arsip
Order.status:        draft | menunggu_pembayaran | dibayar | diproses | dikirim | selesai
                     | dibatalkan | kedaluwarsa | dikembalikan
Product.gender:      laki-laki | perempuan | unisex
Payment.method:      transfer_bca | transfer_mandiri | transfer_bni | transfer_bri | transfer_permata
                     | ewallet_gopay | ewallet_ovo | ewallet_dana | ewallet_shopeepay | qris | cod
Sort:                terbaru | harga_asc | harga_desc | terpopuler | diskon
Voucher.type:        persen | nominal | gratis_ongkir
```

## Bentuk data inti

```ts
ProductCard {
  id: number; slug: string; name: string;
  category: { slug: string; name: string };
  price: number; sale_price: number | null; discount_percent: number; // 0-99
  image: string;                     // URL gambar utama
  rating: number;                    // 0-5, 1 desimal
  review_count: number;
  sizes: string[];                   // Kemasan: ["50 gr","100 gr","250 gr","500 gr"]
  colors: { name: string; hex: string }[]; // Bentuk: Bubuk, Butir, Basah
  stock: number;                     // total stok seluruh varian
  age_min_months: number; age_max_months: number; // opsional saat input; default 0–144
}

ProductDetail = ProductCard & {
  images: string[];                  // 4-6 gambar
  description: string; material: string; care_instructions: string;
  gender: string; weight_gram: number; // gender opsional saat input; default 'unisex'
  variants: { id: number; sku: string; color: string; /* Bentuk */ size: string; /* Kemasan */
              price: number; sale_price: number | null;
              stock: number; reserved_stock: number; available: boolean }[];
  sale_starts_at: string | null; sale_ends_at: string | null;
}

HomeResponse {
  banners: { id: number; title: string; subtitle: string | null; image: string;
             link: string; sort_order: number }[];
  categories: Category[];           // KATEGORI UNGGULAN (is_featured), datar, maks 7 — ikon bulat beranda
  popular_products: ProductCard[];   // maks 8
  new_products: ProductCard[];       // maks 8
}
FlashSaleResponse {
  campaign: { id: number; name: string; starts_at: string | null; ends_at: string | null };
  items: { product: { id: number; slug: string; name: string } | null;
           image: string | null; original_price: number; flash_price: number;
           discount_percent: number; variant: { id: number; size: string | null; color: string | null };
           sold: number; stock_limit: number }[];
}
Category {
  id: number; parent_id: number | null; name: string; slug: string;
  icon: string;                      // key ikon (saus, minyak, cuka, sachet, botol, cabai, rempah, bubuk, ulekan, paket)
  color: string;                     // hex pastel untuk background bulat
  sort_order: number; is_active: boolean;
  is_featured?: boolean;           // true bila tampil sebagai ikon bulat di beranda (maks 7)
  children?: Category[]; product_count: number;
}

CartItem {
  id: number;
  product: { slug: string; name: string; image: string };
  variant: { id: number; color: string; size: string };
  unit_price: number;                // harga efektif (sale bila aktif)
  quantity: number; stock: number;   // stok tersedia utk varian ini
  subtotal: number;
}
Cart {
  id: number; items: CartItem[]; item_count: number;
  subtotal: number;
  voucher: { code: string; type: string; discount: number } | null;
  discount: number;
  shipping_cost: number | null;      // null sampai langkah pengiriman dipilih
  total: number;                     // subtotal - discount (+ shipping_cost bila ada)
}

Order {
  id: number; order_number: string; status: string; created_at: string; expires_at: string | null;
  items: { product_name: string; image: string | null; sku: string; color: string; size: string;
           unit_price: number; quantity: number; subtotal: number }[];
  subtotal: number; shipping_cost: number; discount: number; total: number;
  payment: { method: string; instructions: PaymentInstructions | null; paid_at: string | null } | null;
  address: Address;                  // snapshot
  shipping: { courier: string; service: string; cost: number; etd_days: number } | null;
  shipment: { courier: string; service: string; tracking_number: string | null;
              status: string; shipped_at: string | null } | null;
  timeline: { from_status: string | null; to_status: string; note: string | null; created_at: string }[];
  voucher_code: string | null; notes: string | null;
}

PaymentInstructions {
  kind: "bank" | "ewallet" | "qris" | "cod" | "mayar";
  bank?: string; va_number?: string; account_number?: string; account_name?: string;
  amount: number; qr_image?: string | null;
  checkout_url?: string | null;       // kind=mayar: link checkout Mayar (buka di tab baru)
  steps: string[];                   // langkah bayar, ditampilkan di halaman instruksi
  expires_at: string;
}

Address {
  id?: number; label: string; recipient: string; phone: string;
  province: string; city: string; district: string; postal_code: string;
  detail: string; is_default?: boolean;
}

WishlistItem { product: ProductCard }
```

## Endpoint Publik (storefront)

| Method | Path | Catatan |
|---|---|---|
| GET | `/home` | HomeResponse dalam satu request |
| GET | `/flash-sale` | FlashSaleResponse — campaign berjalan + item (harga flash, kuota terjual); `data: null` bila tak ada. Harga flash otomatis dipakai checkout selama kuota belum habis |
| GET | `/categories` | `data: Category[]` (pohon, hanya `is_active`) |
| GET | `/categories/{slug}/products` | Lihat filter di bawah; `data: ProductCard[]`, `meta` pagination |
| GET | `/search?q=` | filter & sort sama; full-text pg_trgm; `meta: {…, query}` |
| GET | `/products?per_page=&page=&sort=` | seluruh produk aktif (urut `terbaru`), paginasi — section "Semua Produk" di beranda |
| GET | `/products/{slug}` | `data: ProductDetail` |
| GET | `/products/{slug}/related` | `data: ProductCard[]` (maks 8) |
| GET | `/pages/{slug}` | `data: { slug, title, body }` (markdown/dirender frontend) |
| POST | `/auth/otp/request` | `{phone}` → `data: {message, dev_otp?: string}` (`dev_otp` hanya APP_ENV=local) |
| POST | `/auth/otp/verify` | `{phone, code}` → `data: {token, user}` |
| POST | `/auth/register` | `{name, phone, email?, password?}` → `data: {token, user}` |
| POST | `/auth/login` | `{identifier, password}` (email atau telepon) → `data: {token, user}` |
| POST | `/logout` | token wajib |

`User { id, name, email: string | null, phone: string | null, role: "customer" }`

### Query filter listing (kategori & search)

`filter[age]=0-6|6-12|12-24|24-72|72-144` (bulan), `filter[gender]=perempuan|laki-laki|unisex`,
`filter[size]=250 gr`, `filter[color]=#C0392B`, `filter[price_min]=`, `filter[price_max]=`,
`filter[material]=Cabai`, `filter[in_stock]=1`, `sort=`, `page=`, `per_page=` (default 20).
Breadcrumb: respons kategori menyertakan `meta.category: {name, slug, parent: {name, slug}|null}`.

## Keranjang & Checkout

| Method | Path | Body / catatan |
|---|---|---|
| GET | `/cart` | `data: Cart` (tamu via X-Cart-Token, login via Bearer — server satu cart aktif) |
| POST | `/cart/items` | `{variant_id, quantity}` → `data: Cart`. 409 bila stok kurang: `errors.message` |
| PATCH | `/cart/items/{id}` | `{quantity}` → `data: Cart`; validasi stok |
| DELETE | `/cart/items/{id}` | → `data: Cart` |
| DELETE | `/cart/voucher` | Lepas voucher dari cart → `data: Cart` |
| POST | `/cart/merge` | tanpa body; gabungkan cart tamu (X-Cart-Token) ke cart user |
| POST | `/vouchers/validate` | `{code, subtotal}` → `data: {code, type, value, discount}`; 422 bila tidak valid |
| POST | `/shipping/rates` | `{address: {province, city}, total_weight_gram}` → `data: [{courier, service, cost, etd_days}]` urut termurah |
| POST | `/checkout` | `{address: Address (tanpa id = baru) atau address_id, courier, service, shipping_cost, voucher_code?, payment_method, notes?}` → `data: {order: Order}` status `menunggu_pembayaran`, stok di-reserve 60 menit. 409 bila stok berubah |

Validasi checkout (422): telepon `08…`/`+62…`, `postal_code` 5 digit, `detail` ≥ 10 karakter,
`payment_method` wajib dari enum, `shipping_cost` wajib cocok dengan hasil `/shipping/rates`.

## Akun (Bearer)

| Method | Path | Catatan |
|---|---|---|
| GET/PATCH | `/me` | `data: User` |
| GET/POST/PATCH/DELETE | `/me/addresses` | `data: Address[]` / `Address`; default maks 1 |
| GET | `/me/orders?status=` | `data: Order[]` (ringkas, tanpa timeline) |
| GET | `/me/orders/{orderNumber}` | `data: Order` lengkap + timeline |
| GET | `/me/orders/{orderNumber}/tracking` | `data: {shipment, timeline}` |
| GET/POST/DELETE | `/me/wishlist` | POST `{product_id}`, DELETE by product id; `data: WishlistItem[]` |

## Pembayaran

- `GET /orders/{orderNumber}` — **publik dengan ownership check**. Diizinkan bila order
  dimiliki user pada token Bearer, ATAU `guest_token` order cocok dengan header
  `X-Cart-Token`. Selain itu 404. Dipakai halaman instruksi pembayaran tanpa login.
  → `data: { order: Order }`.
- `POST /webhooks/payment/{gateway}` — verifikasi signature (Midtrans: SHA512 of
  `order_id + status_code + gross_amount + server_key`), idempoten (cek status sebelum update),
  update order → `dibayar`, kurangi stok permanen, kirim notifikasi via queue.
  Gateway `mayar`: **wajib lewat secret path**
  `POST /webhooks/payment/mayar/{MAYAR_WEB_TOKEN}` (Mayar tidak mengirim
  signature — kontrak mereka tak punya header verifikasi; URL ber-token jadi
  lapisan pertama, dievaluasi dengan `hash_equals`). Lanjutannya: kecocokan
  `data.productId` (id payment link yang kita buat) dengan baris `payments` DAN
  `data.amount` wajib sama dengan total order; selain event `payment.received`
  di-acknowledge `200 {ignored: true}` tanpa efek; retry webhook tetap `200`
  dengan `idempotent: true`. Path tanpa secret (`/webhooks/payment/mayar`)
  mengembalikan 404.
- Driver gateway dikonfigurasi lewat env (`PAYMENT_GATEWAY=mayar|midtrans|manual`). Mode `manual`:
  instruksi transfer manual (bank toko) + endpoint simulasi (hanya `APP_ENV!=production`):
  `POST /orders/{orderNumber}/simulate-payment` → order jadi `dibayar` (untuk demo/QA lokal).
- Mode `mayar` (**aktif di produksi**): checkout `payment_method: "mayar"` membuat
  payment link via `POST {MAYAR_BASE_URL}/hl/v2/products/payment-link/create`
  (expiredAt & notes maksimal 24 karakter), id link disimpan sebagai
  `payments.gateway_transaction_id`, URL tampil di instruksi. Webhook terdaftar
  sekali lewat `php artisan mayar:register-webhook`.
- Mode `midtrans`: panggil Snap sandbox bila `MIDTRANS_*` terisi; webhook tetap tersedia.

## Admin (Bearer token admin, role `super_admin|admin|gudang|cs`)

| Method | Path | Catatan |
|---|---|---|
| POST | `/admin/login` | `{email, password}` → `{token, user}` |
| GET | `/admin/dashboard/summary` | `{today_sales, new_orders, pending_shipment, low_stock, sales_7d: [{date, total}], top_products: [{name, qty, revenue}], recent_orders: Order[]}` |
| GET/POST | `/admin/products` | list: `?search=&status=&category_id=&low_stock=1`; create payload = ProductInput |
| GET/PUT/DELETE | `/admin/products/{id}` | include `variants[]`, `images[]` |
| POST | `/admin/products/{id}/duplicate` | |
| POST | `/admin/products/{id}/images` | multipart `file`, `alt` → `data: {id, path, url, sort_order}` |
| PATCH | `/admin/images/{id}` | `{sort_order, alt}` / hapus |
| GET | `/admin/products/export` | CSV |
| POST | `/admin/products/import` | multipart CSV; → `{imported, errors: [{line, reason}]}` |
| GET/POST | `/admin/categories` | pohon; PUT/DELETE `/admin/categories/{id}` |
| PATCH | `/admin/variants/{id}/stock` | `{change, reason}` → wajib, tercatat di stock_movements |
| GET | `/admin/orders?status=&date_from=&date_to=&payment=&courier=` | `data: Order[]` |
| GET | `/admin/orders/{id}` | lengkap + payment + address + logs |
| PATCH | `/admin/orders/{id}/status` | `{status, note?}` — log ke order_status_logs, validasi transisi |
| POST | `/admin/orders/{id}/shipment` | `{courier, service, tracking_number}` → status `dikirim` |
| POST | `/admin/orders/{id}/cancel` | `{reason}` |
| GET/POST/PUT/DELETE | `/admin/vouchers` | + `GET /admin/vouchers/{id}/usage` |
| GET/POST/PUT/DELETE | `/admin/banners` | |
| GET/POST/PUT/DELETE | `/admin/flash-sales` | Campaign flash sale + `GET /admin/flash-sales/{id}` (termasuk items) |
| POST/PUT/DELETE | `/admin/flash-sales/{id}/items[/{itemId}]` | Item campaign: `{variant_id, flash_price, stock_limit}`; `flash_price` wajib < harga normal |
| GET | `/admin/flash-sales/variants?search=` | Pemilih varian (produk aktif: nama, harga, stok, gambar) |
| GET/POST/PUT/DELETE | `/admin/pages` | `{slug, title, body}` |
| GET | `/admin/customers` | `?search=`; GET `/admin/customers/{id}` → profil + riwayat |
| GET | `/admin/reports/sales?from=&to=&group_by=day\|product\|category\|payment` | `{rows: [...], totals: {…}}` + `?format=csv` export |
| GET/PATCH | `/admin/settings` | profil toko, rekening bank, ekspedisi aktif, metode bayar aktif, WA number |

`ProductInput { name, slug?, category_id, description, material, care_instructions,
gender?, age_min_months?, age_max_months?, tags: string[], status, weight_gram,
variants: [{sku, color, size, price, sale_price?, sale_starts_at?, sale_ends_at?, stock}] }`
(gender/age opsional di input; default yang dipakai client: `gender=unisex`,
`age_min_months=0`, `age_max_months=144`. Pada varian, `color` = Bentuk dan `size` = Kemasan.)

Transisi status pesanan yang sah:
```
menunggu_pembayaran → dibayar | kedaluwarsa | dibatalkan
dibayar → diproses | dibatalkan
diproses → dikirim | dibatalkan
dikirim → selesai | dikembalikan
```
Setiap perubahan dicatat `order_status_logs` (actor, waktu, note).

## Catatan implementasi driver lingkungan

- Lokal TANPA Redis → `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`.
  `.env.example` menyebut Redis untuk produksi.
- Ongkir: driver `flat` (tarif per kurir dari config/admin settings) sebagai default lokal;
  driver `rajaongkir` aktif bila API key diisi.
- OTP WhatsApp: driver `log` (kode ke log + `dev_otp` di response lokal); driver `whatsapp`
  (Cloud API) aktif bila `WHATSAPP_TOKEN` diisi.
