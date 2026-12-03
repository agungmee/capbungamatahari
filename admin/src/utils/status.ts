import { ORDER_STATUS_LABELS } from '@cbm/shared';

/** Label status produk (contract enum: draft | aktif | arsip). */
export const PRODUCT_STATUS_LABELS: Record<string, string> = {
  draft: 'Draf',
  aktif: 'Aktif',
  arsip: 'Arsip',
};

export type StatusKind = 'order' | 'product';

/** Warna pill per status (token brand: teal/ok/bad/warn). */
export const ORDER_STATUS_TONE: Record<string, string> = {
  draft: 'bg-paper text-muted border border-line',
  menunggu_pembayaran: 'bg-warn/15 text-[#95660f]',
  dibayar: 'bg-teal/12 text-teal-dark',
  diproses: 'bg-teal/12 text-teal-dark',
  dikirim: 'bg-[#e3eefb] text-[#2a5f9e]',
  selesai: 'bg-ok/12 text-[#277a53]',
  dibatalkan: 'bg-bad/12 text-[#b03a30]',
  kedaluwarsa: 'bg-paper text-muted border border-line',
  dikembalikan: 'bg-[#efe8fa] text-[#6a45a6]',
};

export const PRODUCT_STATUS_TONE: Record<string, string> = {
  draft: 'bg-paper text-muted border border-line',
  aktif: 'bg-ok/12 text-[#277a53]',
  arsip: 'bg-[#eef1f1] text-muted border border-line',
};

export function statusLabel(status: string, kind: StatusKind): string {
  const labels = kind === 'order' ? ORDER_STATUS_LABELS : PRODUCT_STATUS_LABELS;
  return labels[status] ?? status;
}

export function statusTone(status: string, kind: StatusKind): string {
  const tones = kind === 'order' ? ORDER_STATUS_TONE : PRODUCT_STATUS_TONE;
  return tones[status] ?? 'bg-paper text-muted border border-line';
}
