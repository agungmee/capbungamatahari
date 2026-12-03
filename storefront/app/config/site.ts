/**
 * Konten statis frontend (teks marketing, navigasi, testimoni).
 * Dipisah dari komponen agar mudah diganti klien tanpa menyentuh layout.
 */

export const ANNOUNCEMENT_BAR =
  'Gratis ongkir untuk pembelian di atas Rp 300.000';

export interface NavLink {
  label: string;
  to: string;
  /** Tampil mulai breakpoint ini (default 'lg'). Dipakai utk menyiakan
   *  ruang nav di layar 1024–1439 tanpa memadatkan header. */
  minBreakpoint?: 'lg' | 'xl';
}

/** Navigasi utama desktop. Kategori punya dropdown terpisah (diambil dari API). */
export const MAIN_NAV: NavLink[] = [
  { label: 'Beranda', to: '/' },
  { label: 'Saus & Dressing', to: '/kategori/saus-dressing' },
  { label: 'Baru Datang', to: '/cari?sort=terbaru', minBreakpoint: 'xl' },
  { label: 'Semua Produk', to: '/cari', minBreakpoint: 'xl' },
  { label: 'Tentang Kami', to: '/tentang', minBreakpoint: 'xl' },
];

export interface Testimonial {
  name: string;
  quote: string;
  rating: number;
}

/** Placeholder testimoni — ganti dengan ulasan pelanggan asli setelah ada (PRD fase 2). */
export const TESTIMONIALS: Testimonial[] = [
  {
    name: 'Rina K.',
    quote: 'Saus tomat dan kecapnya pas, nasi goreng malem-malem jadi favorit keluarga. Pengiriman juga cepat.',
    rating: 5,
  },
  {
    name: 'Dimas P.',
    quote: 'Label kemasan jelas ada tanggal produksinya. Sambal bawangnya pedasnya pas, sekeluarga suka.',
    rating: 5,
  },
  {
    name: 'Ayu S.',
    quote: 'Sudah ketiga kali belanja di sini. Sekali chat lewat WhatsApp langsung dibalas, retur juga gampang.',
    rating: 4,
  },
];

export const FOOTER_SHOP_LINKS: NavLink[] = [
  { label: 'Saus & Dressing', to: '/kategori/saus-dressing' },
  { label: 'Minyak', to: '/kategori/minyak' },
  { label: 'Cuka', to: '/kategori/cuka' },
  { label: 'Bumbu Masak Instant', to: '/kategori/bumbu-masak-instant' },
];

export const FOOTER_HELP_LINKS: NavLink[] = [
  { label: 'Panduan Simpan', to: '/panduan-simpan' },
  { label: 'Kebijakan Retur', to: '/kebijakan-retur' },
  { label: 'FAQ', to: '/faq' },
  { label: 'Kontak', to: '/kontak' },
];

export interface SocialLink {
  label: string;
  href: string;
  /** Path SVG (fill currentColor) — ikon dirender inline agar tak tambah request. */
  path: string;
}

/**
 * Akun resmi Cap Bunga Matahari. URL dibersihkan dari parameter pelacak (cplk/utm_source)
 * agar tautan awet dan tidak membawa jejak kampanye pihak ketiga.
 */
export const SOCIAL_LINKS: SocialLink[] = [
  {
    label: 'Instagram',
    href: 'https://www.instagram.com/contohtoko/',
    path: 'M12 2.2c3.2 0 3.6 0 4.9.1 1.2.1 1.8.2 2.2.4.6.2 1 .5 1.4.9.4.4.7.8.9 1.4.2.4.4 1 .4 2.2.1 1.3.1 1.7.1 4.9s0 3.6-.1 4.9c-.1 1.2-.2 1.8-.4 2.2-.2.6-.5 1-.9 1.4-.4.4-.8.7-1.4.9-.4.2-1 .4-2.2.4-1.3.1-1.7.1-4.9.1s-3.6 0-4.9-.1c-1.2-.1-1.8-.2-2.2-.4-.6-.2-1-.5-1.4-.9-.4-.4-.7-.8-.9-1.4-.2-.4-.4-1-.4-2.2C2.2 15.6 2.2 15.2 2.2 12s0-3.6.1-4.9c.1-1.2.2-1.8.4-2.2.2-.6.5-1 .9-1.4.4-.4.8-.7 1.4-.9.4-.2 1-.4 2.2-.4C8.4 2.2 8.8 2.2 12 2.2zm0 3.8a6 6 0 1 0 0 12 6 6 0 0 0 0-12zm0 9.9a3.9 3.9 0 1 1 0-7.8 3.9 3.9 0 0 1 0 7.8zm7.6-10.1a1.4 1.4 0 1 1-2.8 0 1.4 1.4 0 0 1 2.8 0z',
  },
  {
    label: 'TikTok',
    href: 'https://www.tiktok.com/@contohtoko',
    path: 'M16.5 3c.3 2 1.6 3.6 3.5 3.9v2.7c-1.3.1-2.6-.3-3.7-1v6.1c0 3.2-2.6 5.8-5.8 5.8S4.5 18.9 4.5 15.7c0-3 2.3-5.5 5.2-5.8v2.9c-1.3.3-2.3 1.5-2.3 2.9 0 1.6 1.3 3 3 3s3-1.3 3-3V3h3z',
  },
  {
    label: 'Facebook',
    href: 'https://www.facebook.com/profile.php?id=100000000000000',
    path: 'M14 8.5h2.5V5.5H14c-2.2 0-4 1.8-4 4v2H7.5v3H10v6h3v-6h2.5l.5-3H13V9.5c0-.6.4-1 1-1z',
  },
];

export const PAYMENT_METHODS_LABEL =
  'BCA · Mandiri · BNI · BRI · QRIS · GoPay · OVO · DANA · COD';

/**
 * Ubah format internasional (628…) jadi format lokal yang mudah dibaca.
 * "6285173056635" -> "0851-7305-6635".
 */
export function formatWaNumber(wa: string): string {
  const digits = wa.replace(/\D/g, '');
  const local = digits.startsWith('62') ? `0${digits.slice(2)}` : digits;

  return local.replace(/(\d{4})(\d{4})(\d+)/, '$1-$2-$3');
}

export const BUSINESS_EMAIL = 'cv.candrafoodofficial@gmail.com';
