/** Tipe API bersama — sumber kebenaran: docs/api/contract.md */

export type OrderStatus =
  | 'draft'
  | 'menunggu_pembayaran'
  | 'dibayar'
  | 'diproses'
  | 'dikirim'
  | 'selesai'
  | 'dibatalkan'
  | 'kedaluwarsa'
  | 'dikembalikan';

export type ProductStatus = 'draft' | 'aktif' | 'arsip';
export type Gender = 'laki-laki' | 'perempuan' | 'unisex';
export type VoucherType = 'persen' | 'nominal' | 'gratis_ongkir';

export type PaymentMethod =
  | 'transfer_bca'
  | 'transfer_mandiri'
  | 'transfer_bni'
  | 'transfer_bri'
  | 'transfer_permata'
  | 'ewallet_gopay'
  | 'ewallet_ovo'
  | 'ewallet_dana'
  | 'ewallet_shopeepay'
  | 'qris'
  | 'cod'
  | 'mayar';

/** Status pembayaran: manual = pending → awaiting_verification → success / rejected. */
export type PaymentStatus = 'pending' | 'awaiting_verification' | 'rejected' | 'success' | 'failed' | 'refund';

export type SortKey = 'terbaru' | 'harga_asc' | 'harga_desc' | 'terpopuler' | 'diskon';

export interface Meta {
  current_page?: number;
  last_page?: number;
  per_page?: number;
  total?: number;
  [key: string]: unknown;
}

export interface Paginated<T> {
  data: T[];
  meta: Meta;
}

export interface ColorOption {
  name: string;
  hex: string;
}

export interface ProductCard {
  id: number;
  slug: string;
  name: string;
  category: { slug: string; name: string };
  price: number;
  sale_price: number | null;
  discount_percent: number;
  image: string;
  rating: number;
  review_count: number;
  sizes: string[];
  colors: ColorOption[];
  stock: number;
  age_min_months: number;
  age_max_months: number;
}

export interface ProductVariant {
  id: number;
  sku: string;
  color: string;
  color_hex?: string | null;
  size: string;
  price: number;
  sale_price: number | null;
  /** Harga flash sale campaign aktif (null bila tidak ikut atau kuota habis). */
  flash_price?: number | null;
  stock: number;
  reserved_stock: number;
  /** Berat kotor per varian (gram); null = pakai berat produk. */
  weight_gram?: number | null;
  /** Foto khusus varian ini; null = tampilkan galeri produk. */
  image?: string | null;
  available: boolean;
}

export interface ProductDetail extends ProductCard {
  images: string[];
  description: string;
  material: string;
  care_instructions: string;
  gender: Gender;
  weight_gram: number;
  variants: ProductVariant[];
  sale_starts_at: string | null;
  sale_ends_at: string | null;
  /** Campaign flash sale yang memuat varian produk ini (null = tak ikut). */
  flash_sale?: { name: string; ends_at: string | null } | null;
}

export interface Category {
  id: number;
  parent_id: number | null;
  name: string;
  slug: string;
  icon: string;
  /** Gambar ikon hasil upload admin (bila ada, diprioritaskan di atas ikon vektor). */
  icon_image?: string | null;
  color: string;
  sort_order: number;
  is_active: boolean;
  /** Ditampilkan sebagai ikon bulat di beranda (maks 7, PRD §7.4). */
  is_featured?: boolean;
  product_count: number;
  children?: Category[];
}

export interface Banner {
  id: number;
  title: string;
  subtitle: string | null;
  image: string;
  link: string;
  sort_order: number;
}

export interface HomeResponse {
  banners: Banner[];
  categories: Category[];
  popular_products: ProductCard[];
  new_products: ProductCard[];
}

export interface CartItem {
  id: number;
  product: { slug: string; name: string; image: string };
  variant: { id: number; color: string; size: string; weight_gram: number };
  unit_price: number;
  quantity: number;
  stock: number;
  subtotal: number;
}

export interface Cart {
  id: number;
  items: CartItem[];
  item_count: number;
  subtotal: number;
  voucher: { code: string; type: VoucherType; discount: number } | null;
  discount: number;
  shipping_cost: number | null;
  total: number;
}

export interface Address {
  id?: number;
  label: string;
  recipient: string;
  phone: string;
  province: string;
  city: string;
  district: string;
  postal_code: string;
  detail: string;
  is_default?: boolean;
}

export interface ShippingRate {
  courier: string;
  service: string;
  cost: number;
  etd_days: number;
}

export interface PaymentInstructions {
  kind: 'bank' | 'ewallet' | 'qris' | 'cod' | 'mayar';
  bank?: string;
  va_number?: string;
  account_number?: string;
  account_name?: string;
  amount: number;
  qr_image?: string | null;
  /** Halaman pembayaran Mayar (kind = mayar). */
  checkout_url?: string | null;
  steps: string[];
  expires_at: string;
  /** Pembayaran manual (BCA / QRIS): amount = base_amount + unique_code. */
  base_amount?: number;
  unique_code?: number;
  payment_code?: string;
  bank_logo?: string;
  merchant_name?: string | null;
  verification?: {
    status: PaymentStatus;
    proof_uploaded_at: string | null;
    sender_name: string | null;
    /** Alasan penolakan admin (status rejected). */
    note: string | null;
  };
}

export interface OrderTimelineEntry {
  from_status: string | null;
  to_status: OrderStatus;
  note: string | null;
  created_at: string;
}

export interface Order {
  id: number;
  order_number: string;
  status: OrderStatus;
  created_at: string;
  expires_at: string | null;
  items: {
    product_name: string;
    image: string | null;
    sku: string;
    color: string;
    size: string;
    unit_price: number;
    quantity: number;
    subtotal: number;
  }[];
  subtotal: number;
  shipping_cost: number;
  discount: number;
  total: number;
  payment: {
    method: PaymentMethod;
    status?: PaymentStatus | null;
    payment_code?: string | null;
    amount?: number;
    unique_code?: number;
    instructions: PaymentInstructions | null;
    paid_at: string | null;
  } | null;
  address: Address;
  shipping: { courier: string; service: string; cost: number; etd_days: number } | null;
  shipment: {
    courier: string; service: string; tracking_number: string | null; status: string;
    shipped_at: string | null; delivered_at: string | null; tracking_url: string | null;
    /** Riwayat tracking dari webhook Biteship, urut lama → baru. */
    events?: ShipmentEvent[];
    /** Hanya admin: ongkos kurir aktual dari Biteship & kode layanan. */
    biteship_order_id?: string | null;
    biteship_price?: number | null;
    courier_code?: string | null;
    service_code?: string | null;
  } | null;
  timeline: OrderTimelineEntry[];
  voucher_code: string | null;
  notes: string | null;
}

export interface ShipmentEvent {
  /** Status mentah Biteship (snake_case) atau "waybill". */
  status: string;
  label: string;
  note: string | null;
  occurred_at: string;
}

/** Label status pengiriman lokal (shipments.status). */
export const SHIPMENT_STATUS_LABELS: Record<string, string> = {
  menunggu: 'Menunggu dijemput',
  dikirim: 'Dijemput kurir',
  dalam_perjalanan: 'Dalam perjalanan',
  diterima: 'Diterima',
  terkendala: 'Terkendala',
};

export interface User {
  id: number;
  username?: string | null;
  name: string;
  email: string | null;
  phone: string | null;
  role: 'customer' | 'super_admin' | 'admin' | 'gudang' | 'cs';
}

export interface ApiEnvelope<T> {
  data: T;
  meta?: Meta;
  errors?: Record<string, string[]> & { message?: string };
}

/* ---------- Flash sale ---------- */

export interface FlashSaleCampaign {
  id: number;
  name: string;
  starts_at: string | null;
  ends_at: string | null;
}

export interface FlashSaleItem {
  product: { id: number; slug: string; name: string } | null;
  image: string | null;
  original_price: number;
  flash_price: number;
  discount_percent: number;
  variant: { id: number; size: string | null; color: string | null };
  sold: number;
  stock_limit: number;
}

/** GET /flash-sale — data null saat tidak ada campaign berjalan. */
export interface FlashSaleResponse {
  campaign: FlashSaleCampaign;
  items: FlashSaleItem[];
}
