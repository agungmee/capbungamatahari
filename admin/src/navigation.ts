import type { IconName } from '@/components/ui/icons';
import type { PageKey } from '@/utils/rbac';

export interface NavItem {
  page: PageKey;
  label: string;
  icon: IconName;
  path: string;
  /** Cocokkan path persis (untuk beranda '/'). */
  exact?: boolean;
}

/** Satu sumber untuk sidebar, judul topbar, dan hak akses halaman (PAGE_ROLES). */
export const NAV_ITEMS: NavItem[] = [
  { page: 'dashboard', label: 'Dashboard', icon: 'home', path: '/', exact: true },
  { page: 'products', label: 'Produk', icon: 'cube', path: '/produk' },
  { page: 'categories', label: 'Kategori', icon: 'tag', path: '/kategori' },
  { page: 'stock', label: 'Stok', icon: 'archive', path: '/stok' },
  { page: 'orders', label: 'Pesanan', icon: 'receipt', path: '/pesanan' },
  { page: 'customers', label: 'Pelanggan', icon: 'users', path: '/pelanggan' },
  { page: 'vouchers', label: 'Voucher', icon: 'percent', path: '/voucher' },
  { page: 'flashsales', label: 'Flash Sale', icon: 'bolt', path: '/flash-sale' },
  { page: 'banners', label: 'Banner', icon: 'photo', path: '/banner' },
  { page: 'pages', label: 'Halaman Statis', icon: 'document', path: '/halaman' },
  { page: 'reports', label: 'Laporan', icon: 'chart', path: '/laporan' },
  { page: 'tutorials', label: 'Tutorial', icon: 'play', path: '/tutorial' },
  { page: 'settings', label: 'Pengaturan', icon: 'cog', path: '/pengaturan' },
];

/** Label judul topbar untuk path aktif — ambil NavItem paling panjang yang cocok. */
export function pageTitleFor(path: string): string {
  const match = NAV_ITEMS.filter((item) => path === item.path || path.startsWith(`${item.path}/`))
    .filter((item) => !(item.exact && path !== item.path))
    .sort((a, b) => b.path.length - a.path.length)[0];
  return match?.label ?? 'Cap Bunga Matahari';
}
