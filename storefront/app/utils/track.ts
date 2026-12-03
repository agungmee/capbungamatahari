/**
 * Event analitik (PRD §14). Saat ini log ke console; penghubung GA4 dipasang
 * tetapi tanpa ID sehingga tidak mengirim data. Tambahkan G-XXXX untuk aktif.
 */
const GA4_ID = ''; // mis. 'G-XXXXXXXXXX'

type TrackParams = Record<string, string | number | boolean | undefined>;

export function track(event: string, params: TrackParams = {}): void {
  if (import.meta.dev) {
    // eslint-disable-next-line no-console
    console.debug('[track]', event, params);
  }
  if (!import.meta.client) return;

  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const w = window as unknown as { dataLayer?: unknown[]; gtag?: (...a: unknown[]) => void };
  if (GA4_ID) {
    w.dataLayer = w.dataLayer || [];
    w.dataLayer.push({ event, ...params });
    if (typeof w.gtag === 'function') w.gtag('event', event, params);
  }
}
