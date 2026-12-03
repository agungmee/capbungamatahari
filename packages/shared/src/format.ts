/** Format uang & util bersama storefront/admin. */

/** Rp 14.000 — format Indonesia, dipakai di seluruh aplikasi (PRD §7.5). */
export function formatRupiah(value: number): string {
  return `Rp ${Math.round(value)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
}

/** 99000 -> "Rp99.000" tanpa spasi (untuk grid padat admin). */
export function formatRupiahCompact(value: number): string {
  return `Rp${formatRupiah(value).slice(3)}`;
}

/** "2026-10-13T10:00:00+07:00" -> "13 Okt 2026, 10.00" (WIB). */
export function formatDateTime(id: string): string {
  const d = new Date(id);
  return new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
  }).format(d);
}

export function formatDate(id: string): string {
  const d = new Date(id);
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeZone: 'Asia/Jakarta' }).format(d);
}

export const SORT_OPTIONS = [
  { key: 'terbaru', label: 'Terbaru' },
  { key: 'harga_asc', label: 'Harga terendah' },
  { key: 'harga_desc', label: 'Harga tertinggi' },
  { key: 'terpopuler', label: 'Terpopuler' },
  { key: 'diskon', label: 'Diskon terbesar' },
] as const;

export const PAYMENT_LABELS: Record<string, string> = {
  mayar: 'QRIS, VA & E-Wallet',
  transfer_bca: 'Transfer Bank BCA',
  transfer_mandiri: 'Transfer Bank Mandiri',
  transfer_bni: 'Transfer Bank BNI',
  transfer_bri: 'Transfer Bank BRI',
  transfer_permata: 'Transfer Bank Permata',
  ewallet_gopay: 'GoPay',
  ewallet_ovo: 'OVO',
  ewallet_dana: 'DANA',
  ewallet_shopeepay: 'ShopeePay',
  qris: 'QRIS',
  cod: 'Bayar di Tempat (COD)',
};

export const PAYMENT_GROUPS: { label: string; methods: string[] }[] = [
  { label: 'Pembayaran Online (Mayar)', methods: ['mayar'] },
  { label: 'Transfer Bank', methods: ['transfer_bca', 'transfer_mandiri', 'transfer_bni', 'transfer_bri', 'transfer_permata'] },
  { label: 'E-Wallet', methods: ['ewallet_gopay', 'ewallet_ovo', 'ewallet_dana', 'ewallet_shopeepay'] },
  { label: 'Lainnya', methods: ['qris', 'cod'] },
];

export const ORDER_STATUS_LABELS: Record<string, string> = {
  draft: 'Draf',
  menunggu_pembayaran: 'Menunggu Pembayaran',
  dibayar: 'Dibayar',
  diproses: 'Sedang Diproses',
  dikirim: 'Dikirim',
  selesai: 'Selesai',
  dibatalkan: 'Dibatalkan',
  kedaluwarsa: 'Kedaluwarsa',
  dikembalikan: 'Dikembalikan',
};

/** Urutan langkah status untuk timeline. */
export const ORDER_STATUS_FLOW: string[] = [
  'menunggu_pembayaran',
  'dibayar',
  'diproses',
  'dikirim',
  'selesai',
];

/** Validasi nomor telepon Indonesia (PRD §7.8). */
export function isValidPhone(value: string): boolean {
  return /^(?:08|628|\+628)\d{7,12}$/.test(value.replace(/[\s-]/g, ''));
}

export function normalizePhone(value: string): string {
  const v = value.replace(/[\s-]/g, '');
  if (v.startsWith('+62')) return v;
  if (v.startsWith('62')) return `+${v}`;
  return v;
}
