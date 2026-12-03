/**
 * Identitas visual toko (logo & favicon) dari pengaturan admin.
 * Diisi di layout default (SSR) lewat GET /api/v1/brand; komponen cukup
 * membaca useState ini sehingga SPA navigasi tetap punya nilainya.
 */
import type { Ref } from 'vue';

export interface BrandInfo {
  store_name: string | null;
  logo_url: string | null;
  favicon_url: string | null;
}

export function useBrand(): Ref<BrandInfo> {
  return useState<BrandInfo>('brand', () => ({
    store_name: null,
    logo_url: null,
    favicon_url: null,
  }));
}

/** MIME type sederhana dari ekstensi file brand.
 *  URL upload membawa cache-buster ?v=… — buang dulu agar ekstensi terbaca
 *  (tanpa ini, favicon.svg salah dilabeli image/png dan bisa ditolak browser). */
export function brandIconType(url: string | null): string {
  if (!url) return 'image/x-icon';
  const clean = url.split('?')[0]?.split('#')[0] ?? '';
  const ext = clean.split('.').pop()?.toLowerCase() ?? '';
  if (ext === 'svg') return 'image/svg+xml';
  if (ext === 'png') return 'image/png';
  if (ext === 'webp') return 'image/webp';
  if (ext === 'ico') return 'image/x-icon';
  return 'image/png';
}
