/**
 * Tipe respons endpoint admin — sumber kebenaran: docs/api/contract.md.
 * Field yang tidak disebut contract (usersai/shape turunan) ditandai komentar.
 */

import type {
  Address,
  Gender,
  Order,
  OrderStatus,
  ProductStatus,
  VoucherType,
} from '@cbm/shared';

/* ---------- Auth ---------- */

/** POST /admin/login -> { token, user } (role: super_admin|admin|gudang|cs). */
export interface AdminLoginResponse {
  token: string;
  user: AdminUser;
}

export interface AdminUser {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  role: 'super_admin' | 'admin' | 'gudang' | 'cs';
}

export type AdminRole = AdminUser['role'];

/* ---------- Dashboard ---------- */

export interface SalesPoint {
  date: string;
  total: number;
}

export interface TopProduct {
  name: string;
  qty: number;
  revenue: number;
}

/** GET /admin/dashboard/summary. conversion_rate: "bila tersedia" (opsional). */
export interface DashboardSummary {
  today_sales: number;
  new_orders: number;
  pending_shipment: number;
  low_stock: number;
  conversion_rate?: number | null;
  sales_7d: SalesPoint[];
  top_products: TopProduct[];
  recent_orders: Order[];
}

/* ---------- Produk ---------- */

/** Baris list admin (mirip ProductCard + status; contract tidak merinci list). */
export interface AdminProductRow {
  id: number;
  /** Kunci acak untuk URL edit (/admin/produk/{key}) — id tidak dipakai di URL. */
  edit_key: string;
  slug: string;
  name: string;
  status: ProductStatus;
  category: { slug: string; name: string };
  price: number;
  sale_price: number | null;
  discount_percent?: number;
  image: string;
  stock: number;
  variants_count?: number;
  created_at?: string;
  updated_at?: string;
}

export interface AdminProductImage {
  id: number;
  path: string;
  url: string;
  sort_order: number;
  alt: string | null;
}

export interface AdminVariantDetail {
  id: number;
  sku: string;
  color: string;
  size: string;
  price: number;
  sale_price: number | null;
  /** Jadwal promo per varian; detail API mengekspos jendela level produk
   *  (sale_starts_at/sale_ends_at) — form menyebarkannya ke tiap baris. */
  sale_starts_at?: string | null;
  sale_ends_at?: string | null;
  stock: number;
  reserved_stock?: number;
  available?: boolean;
  /** Berat varian (gram); null = ikut berat produk. */
  weight_gram?: number | null;
}

/** GET /admin/products/{key} — "include variants[], images[]". */
export interface AdminProductDetail {
  id: number;
  /** Kunci acak URL edit (bukan id) — dipakai router.replace setelah create. */
  edit_key: string;
  slug: string;
  name: string;
  category_id: number;
  category?: { id: number; slug: string; name: string };
  description: string;
  material: string;
  care_instructions: string;
  gender: Gender;
  age_min_months: number;
  age_max_months: number;
  tags: string[];
  status: ProductStatus;
  weight_gram: number;
  sale_starts_at?: string | null;
  sale_ends_at?: string | null;
  meta?: { seo_title?: string; seo_description?: string } | null;
  variants: AdminVariantDetail[];
  images: AdminProductImage[];
}

export interface ProductVariantInput {
  sku: string;
  color: string;
  size: string;
  price: number;
  sale_price?: number | null;
  sale_starts_at?: string | null;
  sale_ends_at?: string | null;
  stock: number;
  /** Berat varian (gram); kosong = ikut berat produk. */
  weight_gram?: number | null;
}

/** Bentuk payload persis contract. */
export interface ProductInput {
  name: string;
  slug?: string;
  category_id: number;
  description: string;
  material: string;
  care_instructions: string;
  gender: Gender;
  age_min_months: number;
  age_max_months: number;
  tags: string[];
  status: ProductStatus;
  weight_gram: number;
  variants: ProductVariantInput[];
  /** Luar contract: PRD §9.9 mewajibkan meta SEO; products.meta = jsonb (PRD §11). */
  meta?: { seo_title?: string; seo_description?: string };
}

/** POST /admin/products/import */
export interface ImportResult {
  imported: number;
  errors: { line: number; reason: string }[];
}

/* ---------- Varian / Stok ---------- */

/** GET /admin/variants?search=&low_stock=1 (keputusan kontrak; list varian untuk halaman Stok). */
export interface AdminVariantRow {
  id: number;
  product_id: number;
  product_name: string;
  /** edit_key produk utk link /admin/produk/{key} (id tidak dipakai di URL). */
  product_edit_key: string;
  sku: string;
  color: string;
  size: string;
  stock: number;
  reserved_stock: number;
  price: number;
  sale_price: number | null;
}

/** PATCH /admin/variants/{id}/stock */
export interface StockAdjustInput {
  change: number;
  reason: string;
}

/* ---------- Kategori ---------- */

export interface CategoryInput {
  parent_id: number | null;
  name: string;
  slug?: string;
  icon: string;
  color: string;
  sort_order: number;
  is_active: boolean;
  /** Ditampilkan sebagai ikon bulat di beranda (maks 7). */
  is_featured?: boolean;
}

/* ---------- Pesanan ---------- */

/** GET /admin/orders/{id} — "lengkap + payment + address + logs". */
export interface AdminOrderLog {
  from_status: string | null;
  to_status: OrderStatus;
  note: string | null;
  actor?: string | { name: string } | null;
  created_at: string;
}

/** Detail pembayaran manual yang hanya dikirim ke admin. */
export interface AdminOrderPayment extends NonNullable<Order['payment']> {
  proof?: { url: string; uploaded_at: string | null; sender_name: string | null; is_pdf: boolean } | null;
  verified_at?: string | null;
  verified_by?: string | null;
  verification_note?: string | null;
}

export interface AdminOrder extends Omit<Order, 'payment'> {
  payment: AdminOrderPayment | null;
  /** Log order_status_logs (actor + waktu); fallback ke Order.timeline. */
  logs?: AdminOrderLog[];
  /** Berat total barang (gram) — untuk label pengiriman. */
  total_weight_gram?: number;
  customer?: { id?: number; name?: string; phone?: string | null } | null;
}

/** POST /admin/orders/{id}/shipment */
export interface ShipmentInput {
  courier: string;
  service: string;
  tracking_number: string;
}

/** PATCH /admin/orders/{id}/status */
export interface OrderStatusInput {
  status: OrderStatus;
  note?: string;
}

/** POST /admin/orders/{id}/cancel */
export interface OrderCancelInput {
  reason: string;
}

/** Transisi sah sesuai contract. */
export const ORDER_TRANSITIONS: Record<string, OrderStatus[]> = {
  draft: [],
  menunggu_pembayaran: ['dibayar', 'kedaluwarsa', 'dibatalkan'],
  dibayar: ['diproses', 'dibatalkan'],
  diproses: ['dikirim', 'dibatalkan'],
  dikirim: ['selesai', 'dikembalikan'],
  selesai: [],
  dibatalkan: [],
  kedaluwarsa: [],
  dikembalikan: [],
};

/* ---------- Pelanggan ---------- */

/** GET /admin/customers — shape disimpulkan dari kebutuhan PRD §10.2. */
export interface CustomerRow {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  total_spent: number;
  orders_count: number;
  last_order_at: string | null;
  created_at?: string;
}

/** GET /admin/customers/{id} — profil + riwayat pesanan. */
export interface CustomerDetail extends CustomerRow {
  addresses?: Address[];
  orders?: AdminOrder[];
}

/* ---------- Voucher ---------- */

export interface AdminVoucher {
  id: number;
  code: string;
  type: VoucherType;
  value: number;
  min_spend: number;
  max_discount: number | null;
  usage_limit: number | null;
  usage_per_user: number | null;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  used_count?: number;
  created_at?: string;
}

export type VoucherInput = Omit<AdminVoucher, 'id' | 'used_count' | 'created_at'>;

/* ---------- Banner ---------- */

/** PRD §11: banners = title, image_path, mobile_image_path, link, starts_at, ends_at, sort_order, is_active. */
export interface AdminBanner {
  id: number;
  title: string;
  subtitle?: string | null;
  image: string;
  mobile_image?: string | null;
  link: string;
  starts_at?: string | null;
  ends_at?: string | null;
  sort_order: number;
  is_active?: boolean;
}

/** Payload save banner: file dikirim multipart (deviasi — contract tidak menyebut upload banner). */
export interface BannerInput {
  title: string;
  subtitle?: string | null;
  link: string;
  starts_at?: string | null;
  ends_at?: string | null;
  sort_order: number;
  is_active: boolean;
}

/* ---------- Halaman statis ---------- */

export interface StaticPage {
  id: number;
  slug: string;
  title: string;
  body: string;
  updated_by?: string | null;
  updated_at?: string;
}

export type StaticPageInput = { slug: string; title: string; body: string };

/* ---------- Laporan ---------- */

/** GET /admin/reports/sales — row shape bergantung group_by; diproses generik. */
export interface ReportResponse {
  rows: Record<string, string | number | null>[];
  totals: Record<string, number | null>;
  /** Pemisah bayar: ringkasan lunas vs belum dibayar untuk rentang yang sama. */
  summary?: {
    paid: { orders: number; total: number };
    unpaid: { orders: number; total: number };
  };
}

export type ReportGroupBy = 'day' | 'product' | 'category' | 'payment';

/* ---------- Pengaturan ---------- */

export interface CourierSetting {
  courier: string;
  service: string;
  /** Harga & estimasi tidak lagi diatur manual (otomatis dari Biteship);
   *  field dipertahankan opsional agar kompatibel respons lama. */
  cost?: number;
  etd_days?: number;
  is_active: boolean;
}

/** GET/PATCH /admin/settings — profil, brand (logo/favicon), alamat lengkap
 *  untuk asal ekspedisi, bank, dan daftar layanan ekspedisi. */
export interface AdminSettings {
  store_name: string;
  store_email: string;
  store_phone: string;
  store_address: string;
  store_district: string | null;
  store_city: string | null;
  store_province: string | null;
  store_postal_code: string | null;
  store_latitude: number | string | null;
  store_longitude: number | string | null;
  store_logo_url: string | null;
  store_favicon_url: string | null;
  whatsapp_number: string;
  /** Tujuan pembayaran — HANYA-BACA, dikunci di server (bukan dari admin). */
  payment_lock?: PaymentLock;
  /** Kesiapan alamat gudang sebagai asal pengiriman Biteship. */
  shipping_origin?: ShippingOriginStatus;
  couriers: CourierSetting[];
}

export interface ShippingOriginStatus {
  ready: boolean;
  missing: string[];
  full_address: string;
  /** Kunci production terpasang & ongkir checkout memakai Biteship. */
  biteship_live: boolean;
}

export interface PaymentLock {
  bank_account: BankAccount | null;
  qris_merchant_name: string | null;
  /** URL gambar QRIS terverifikasi; null bila belum dipasang / file berubah. */
  qris_image: string | null;
}

export interface BankAccount {
  bank: string;
  account_number: string;
  account_name: string;
}

/** Entri daftar ekspedisi resmi Biteship (GET /admin/biteship/couriers). */
export interface BiteshipCourier {
  code: string;
  name: string;
  services: string[];
}

/* ---------- Flash sale ---------- */

export type FlashSaleStatus = 'nonaktif' | 'terjadwal' | 'berlangsung' | 'selesai';

/** Campaign flash sale: periode aktif + jumlah produk (item) di dalamnya. */
export interface AdminFlashSaleCampaign {
  id: number;
  name: string;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  sort_order: number;
  status: FlashSaleStatus;
  items_count: number;
}

/** Item campaign: satu varian produk dengan harga flash + kuota. */
export interface AdminFlashSaleItem {
  id: number;
  variant_id: number;
  product: { id: number; name: string; slug: string };
  variant: { id: number; size: string; color: string; sku: string; price: number; stock: number };
  image: string | null;
  flash_price: number;
  stock_limit: number;
  sold: number;
  sort_order: number;
}

/** Hasil pencarian varian untuk pemilih item campaign. */
export interface FlashSaleVariantResult {
  id: number;
  product_id: number;
  product_name: string;
  product_slug: string;
  size: string;
  color: string;
  sku: string;
  price: number;
  stock: number;
  image: string | null;
}

