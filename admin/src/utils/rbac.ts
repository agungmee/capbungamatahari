import type { AdminRole } from '@/api/admin-types';

/**
 * RBAC admin (PRD §10.1 + ketentuan assignment):
 * - super_admin / admin  : seluruh modul penuh
 * - gudang               : stok + pesanan saja, tanpa harga/laporan
 * - cs                   : pesanan + pelanggan (read), tanpa aksi hapus/manajemen status
 */
export type PageKey =
  | 'dashboard'
  | 'products'
  | 'categories'
  | 'stock'
  | 'orders'
  | 'customers'
  | 'vouchers'
  | 'flashsales'
  | 'banners'
  | 'pages'
  | 'reports'
  | 'tutorials'
  | 'settings';

export const PAGE_ROLES: Record<PageKey, AdminRole[]> = {
  dashboard: ['super_admin', 'admin'],
  products: ['super_admin', 'admin'],
  categories: ['super_admin', 'admin'],
  stock: ['super_admin', 'admin', 'gudang'],
  orders: ['super_admin', 'admin', 'gudang', 'cs'],
  customers: ['super_admin', 'admin', 'cs'],
  vouchers: ['super_admin', 'admin'],
  flashsales: ['super_admin', 'admin'],
  banners: ['super_admin', 'admin'],
  pages: ['super_admin', 'admin'],
  reports: ['super_admin', 'admin'],
  tutorials: ['super_admin', 'admin'],
  settings: ['super_admin', 'admin'],
};

export const ROLE_LABELS: Record<string, string> = {
  super_admin: 'Super Admin',
  admin: 'Admin Toko',
  gudang: 'Staf Gudang',
  cs: 'Customer Service',
};

export function can(role: string | null | undefined, page: PageKey): boolean {
  return !!role && PAGE_ROLES[page].includes(role as AdminRole);
}

/** Semua role kecuali gudang boleh melihat angka rupiah (PRD §10.1). */
export function canSeePrices(role: string | null | undefined): boolean {
  return role !== 'gudang';
}

/** Aksi manual pesanan: tombol "Proses" (booking pengiriman Biteship). */
export function canProcessOrders(role: string | null | undefined): boolean {
  return role === 'super_admin' || role === 'admin' || role === 'gudang';
}

/** Aksi destruktif (hapus data) — CS tidak boleh (PRD §10.1). */
export function canDelete(role: string | null | undefined): boolean {
  return role === 'super_admin' || role === 'admin';
}

/** Halaman pertama yang berhak dibuka role tsb (tujuan redirect guard). */
export function homePathFor(role: string | null | undefined): string {
  if (can(role, 'dashboard')) return '/';
  if (can(role, 'stock')) return '/stok';
  if (can(role, 'orders')) return '/pesanan';
  return '/login';
}

/** Verifikasi pembayaran manual (uang masuk / tolak bukti). */
export function canVerifyPayments(role: string | null | undefined): boolean {
  return role === 'super_admin' || role === 'admin';
}
