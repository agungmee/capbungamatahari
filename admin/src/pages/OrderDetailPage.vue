<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import JsBarcode from 'jsbarcode';
import { qrSvg, storefrontHost, storefrontUrl } from '@/utils/qr';

import type { PaymentInstructions } from '@cbm/shared';
import type { AdminOrder, AdminOrderLog, AdminSettings } from '@/api/admin-types';
import { ApiError, apiGet, assetUrl } from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { canSeePrices, canVerifyPayments } from '@/utils/rbac';
import PaymentVerificationCard from '@/components/PaymentVerificationCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { ORDER_STATUS_LABELS, PAYMENT_LABELS, SHIPMENT_STATUS_LABELS, formatDateTime, formatRupiah } from '@cbm/shared';

const route = useRoute();
const auth = useAuthStore();
const toast = useToastStore();

const role = computed(() => auth.user?.role ?? null);
const pricesVisible = computed(() => canSeePrices(role.value));

const order = ref<AdminOrder | null>(null);
const loading = ref(true);
const loadError = ref('');

/** Gambar item yang sumbernya hilang (mis. produk sudah dihapus dari
 * katalog) → kotak placeholder, bukan broken image. */
const gagalGambar = ref<Record<number, boolean>>({});

const instructions = computed<PaymentInstructions | null>(
  () => order.value?.payment?.instructions ?? null,
);

const history = computed<AdminOrderLog[]>(() => {
  const current = order.value;
  if (!current) return [];
  return current.logs ?? current.timeline;
});

const INSTRUCTION_KIND_LABELS: Record<PaymentInstructions['kind'], string> = {
  bank: 'Transfer Bank',
  ewallet: 'E-Wallet',
  qris: 'Pembayaran QRIS',
  cod: 'Bayar di Tempat (COD)',
  mayar: 'Pembayaran Mayar (QRIS, VA & E-Wallet)',
};

/** Link pembayaran Mayar untuk pesanan yang belum dibayar. */
const mayarCheckoutUrl = computed<string | null>(() => {
  const current = order.value;
  if (!current || current.status !== 'menunggu_pembayaran') return null;
  const url = current.payment?.instructions?.checkout_url;
  return current.payment?.instructions?.kind === 'mayar' && url ? url : null;
});

async function salinLinkMayar() {
  if (!mayarCheckoutUrl.value) return;
  try {
    await navigator.clipboard.writeText(mayarCheckoutUrl.value);
    toast.push('Link pembayaran disalin', 'success');
  } catch {
    toast.push('Gagal menyalin — salin manual dari tombol buka.', 'error');
  }
}

// --- Cetak label pengiriman (tersedia selama resi sudah terbit — termasuk
// pesanan Selesai untuk cetak ulang/arsip — kecuali Dibatalkan).
// Barcode Code128 dari nomor resi. ---

const labelModal = reactive({ open: false });
/** Logo brand di header label — bila berkas gagal dimuat, kembali ke teks. */
const labelLogoTampil = ref(true);
const barcodeEl = ref<SVGSVGElement | null>(null);
const store = ref<AdminSettings | null>(null);

async function loadStore() {
  try {
    const { data } = await apiGet<AdminSettings>('/admin/settings');
    store.value = data;
  } catch {
    // Pengaturan gagal dimuat bukan hal kritis — label tetap tercetak.
  }
}

const resi = computed(() => order.value?.shipment?.tracking_number ?? '');

const bisaCetakLabel = computed(() => {
  const current = order.value;
  return !!current?.shipment?.tracking_number && current.status !== 'dibatalkan';
});

const alamatTujuan = computed(() => {
  const a = order.value?.address;
  if (!a) return '—';
  return [a.detail, a.district, a.city, a.province, a.postal_code].filter(Boolean).join(', ');
});

const alamatToko = computed(() => {
  const s = store.value;
  if (!s) return '';
  const alamat = [s.store_address, s.store_district, s.store_city, s.store_province].filter(Boolean).join(', ');
  const kodePos = (s.store_postal_code ?? '').trim();
  // Hindari kode pos ganda bila sudah tercantum di alamat.
  return kodePos && !alamat.endsWith(kodePos) ? `${alamat} ${kodePos}` : alamat;
});

const jumlahBarang = computed(() =>
  (order.value?.items ?? []).reduce((sum, item) => sum + item.quantity, 0),
);

/** QR menuju website (dengan penanda sumber) — dicetak di kaki label. */
const labelQr = ref('');
async function buatLabelQr() {
  if (labelQr.value) return;
  try {
    labelQr.value = await qrSvg(
      storefrontUrl('/', { utm_source: 'label', utm_medium: 'paket', utm_campaign: 'reorder' }),
    );
  } catch {
    // QR gagal dibuat — label tetap tercetak tanpa QR.
  }
}

watch(
  () => labelModal.open,
  async (open) => {
    if (open) await buatLabelQr();
    if (!open || !resi.value) return;
    await nextTick();
    if (!barcodeEl.value) return;
    try {
      JsBarcode(barcodeEl.value, resi.value, {
        format: 'CODE128',
        displayValue: false,
        margin: 0,
        height: 60,
        width: 2,
      });
    } catch {
      // Nomor di luar charset Code128 — label tetap tercetak tanpa barcode.
    }
  },
);

const labelEl = ref<HTMLElement | null>(null);

/**
 * Cetak tepat satu lembar 100×150 mm: salinan label (barcode sudah
 * ter-render) dipindah ke akar khusus cetak di luar modal & aplikasi, lalu
 * semua elemen lain disembunyikan (display:none — tidak memakan halaman).
 */
function cetakLabel() {
  if (!labelEl.value) return;
  const root = document.createElement('div');
  root.id = 'label-print-root';
  root.appendChild(labelEl.value.cloneNode(true));
  document.body.appendChild(root);
  document.body.classList.add('printing-label');
  const cleanup = () => {
    document.body.classList.remove('printing-label');
    root.remove();
    window.removeEventListener('afterprint', cleanup);
  };
  window.addEventListener('afterprint', cleanup);
  window.print();
  // Sebagian browser tidak memicu afterprint — bersihkan setelah dialog.
  setTimeout(cleanup, 1000);
}

/* ---------- Tracking pengiriman ---------- */
const trackingEvents = computed(() => [...(order.value?.shipment?.events ?? [])].reverse());
const selisihOngkir = computed(() => {
  const s = order.value?.shipment;
  if (!s || s.biteship_price == null || !order.value) return null;
  return order.value.shipping_cost - s.biteship_price;
});
const beratLabel = computed(() => {
  const g = order.value?.total_weight_gram ?? 0;
  return g >= 1000 ? `${(g / 1000).toLocaleString('id-ID', { maximumFractionDigits: 2 })} kg` : `${g} g`;
});

// Selama pesanan masih di jalan, segarkan diam-diam tiap 60 detik agar
// update webhook Biteship (resi, status) langsung terlihat.
let refreshTimer: ReturnType<typeof setInterval> | undefined;
function startAutoRefresh() {
  stopAutoRefresh();
  refreshTimer = setInterval(async () => {
    if (!order.value || !['diproses', 'dikirim'].includes(order.value.status) || document.hidden || labelModal.open) return;
    try {
      const { data } = await apiGet<AdminOrder>(`/admin/orders/${route.params.id}`);
      order.value = data;
    } catch {
      /* diam: coba lagi berikutnya */
    }
  }, 60_000);
}
function stopAutoRefresh() {
  if (refreshTimer) clearInterval(refreshTimer);
}
onBeforeUnmount(stopAutoRefresh);

async function load() {
  loading.value = true;
  loadError.value = '';
  gagalGambar.value = {};
  try {
    const { data } = await apiGet<AdminOrder>(`/admin/orders/${route.params.id}`);
    order.value = data;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat detail pesanan.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  load();
  loadStore();
  startAutoRefresh();
});
</script>

<template>
  <div>
    <PageHeader title="Detail Pesanan" :subtitle="order?.order_number">
      <template #actions>
        <router-link to="/pesanan" class="btn btn-outline">Kembali ke daftar</router-link>
        <button type="button" class="btn btn-outline" :disabled="loading" @click="load">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
      </template>
    </PageHeader>

    <div v-if="loadError && !loading" class="card flex flex-col items-center gap-3 p-8 text-center">
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else-if="loading || !order" class="card space-y-3 p-5" aria-busy="true">
      <div class="h-3 w-32 animate-pulse rounded bg-line"></div>
      <div class="h-7 w-56 animate-pulse rounded bg-line"></div>
      <div class="h-3 w-72 animate-pulse rounded bg-line"></div>
      <div class="h-3 w-64 animate-pulse rounded bg-line"></div>
      <div class="h-3 w-48 animate-pulse rounded bg-line"></div>
    </div>

    <template v-else>
      <!-- Pembayaran manual (BCA / QRIS): cocokkan dana & verifikasi bukti -->
      <PaymentVerificationCard
        v-if="pricesVisible && order.payment?.payment_code"
        class="mb-4"
        :order="order"
        :can-verify="canVerifyPayments(role)"
        @updated="order = $event"
      />

      <div class="grid gap-4 lg:grid-cols-2">
        <!-- 1. Ringkasan -->
        <section class="card p-5">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 class="section-title">Ringkasan</h2>
              <p class="mt-2 text-lg font-semibold text-ink">{{ order.order_number }}</p>
              <p class="text-sm text-muted">{{ formatDateTime(order.created_at) }}</p>
            </div>
            <StatusPill :status="order.status" />
          </div>
          <p v-if="order.expires_at" class="mt-2 text-xs text-warn">
            Berlaku sampai {{ formatDateTime(order.expires_at) }}
          </p>
          <dl v-if="pricesVisible" class="mt-4 space-y-2 text-sm">
            <div class="flex justify-between border-b border-line pb-2">
              <dt class="text-muted">Subtotal</dt>
              <dd class="font-medium text-ink">{{ formatRupiah(order.subtotal) }}</dd>
            </div>
            <div class="flex justify-between border-b border-line pb-2">
              <dt class="text-muted">Ongkos kirim</dt>
              <dd class="font-medium text-ink">{{ formatRupiah(order.shipping_cost) }}</dd>
            </div>
            <div class="flex justify-between border-b border-line pb-2">
              <dt class="text-muted">Diskon</dt>
              <dd class="font-medium text-ink">{{ formatRupiah(order.discount) }}</dd>
            </div>
            <div v-if="order.voucher_code" class="flex justify-between border-b border-line pb-2">
              <dt class="text-muted">Voucher</dt>
              <dd class="font-medium text-ink">{{ order.voucher_code }}</dd>
            </div>
            <div class="flex justify-between pt-1">
              <dt class="font-semibold text-ink">Total</dt>
              <dd class="font-semibold text-teal">{{ formatRupiah(order.total) }}</dd>
            </div>
          </dl>
        </section>

        <!-- 4. Alamat -->
        <section class="card p-5">
          <h2 class="section-title">Alamat Pengiriman</h2>
          <div class="mt-3 space-y-1 text-sm">
            <p class="font-semibold text-ink">{{ order.address.recipient }}</p>
            <p class="text-muted">{{ order.address.phone }}</p>
            <p>
              <span class="badge border border-line bg-paper text-muted">
                {{ order.address.label }}
              </span>
            </p>
            <p class="text-ink">
              {{ order.address.province }}, {{ order.address.city }}, {{ order.address.district }}
              {{ order.address.postal_code }}
            </p>
            <p class="text-muted">{{ order.address.detail }}</p>
          </div>
        </section>
      </div>

      <!-- 2. Item -->
      <section class="card mt-4 p-5">
        <h2 class="section-title">Item Pesanan</h2>
        <div class="table-wrap mt-3">
          <table class="table">
            <thead>
              <tr>
                <th class="th">Gambar</th>
                <th class="th">Nama Produk</th>
                <th class="th">SKU</th>
                <th class="th">Bentuk</th>
                <th class="th">Kemasan</th>
                <th v-if="pricesVisible" class="th">Harga Satuan</th>
                <th class="th">Qty</th>
                <th v-if="pricesVisible" class="th">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(item, index) in order.items" :key="index">
                <td class="td">
                  <img
                    v-if="item.image && !gagalGambar[index]"
                    :src="assetUrl(item.image)"
                    :alt="item.product_name"
                    class="h-12 aspect-[3/4] rounded-md border border-line object-cover"
                    @error="gagalGambar[index] = true"
                  />
                  <span
                    v-else-if="item.image"
                    class="flex h-12 w-9 items-center justify-center rounded-md border border-line bg-surface"
                    title="Gambar tidak tersedia"
                  >
                    <AppIcon name="photo" :size="16" class="text-muted" />
                  </span>
                  <span v-else class="text-muted">—</span>
                </td>
                <td class="td font-medium text-ink">{{ item.product_name }}</td>
                <td class="td whitespace-nowrap text-muted">{{ item.sku }}</td>
                <td class="td">{{ item.color }}</td>
                <td class="td">{{ item.size }}</td>
                <td v-if="pricesVisible" class="td whitespace-nowrap">
                  {{ formatRupiah(item.unit_price) }}
                </td>
                <td class="td">{{ item.quantity }}</td>
                <td v-if="pricesVisible" class="td whitespace-nowrap">
                  {{ formatRupiah(item.subtotal) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <!-- 3. Pembayaran (tanpa harga: gudang tidak boleh melihat) -->
        <section v-if="pricesVisible" class="card p-5">
          <h2 class="section-title">Pembayaran</h2>
          <template v-if="order.payment">
            <div class="mt-3 space-y-1 text-sm">
              <p>
                Metode:
                <span class="font-medium text-ink">
                  {{ PAYMENT_LABELS[order.payment.method] ?? order.payment.method }}
                </span>
              </p>
              <p v-if="order.payment.paid_at" class="text-muted">
                Dibayar {{ formatDateTime(order.payment.paid_at) }}
              </p>
              <p v-else class="text-warn">Belum dibayar</p>
            </div>

            <!-- Mayar: pintu ke halaman pembayaran untuk pesanan yang belum dibayar -->
            <div v-if="mayarCheckoutUrl" class="mt-3 flex flex-wrap items-center gap-2">
              <a
                :href="mayarCheckoutUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="btn btn-primary"
              >
                Bayar via Mayar
                <span aria-hidden="true">↗</span>
              </a>
              <button type="button" class="btn btn-outline" @click="salinLinkMayar">
                Salin link
              </button>
            </div>

            <div v-if="instructions" class="mt-4 rounded-lg border border-line bg-paper p-4 text-sm">
              <p class="section-title">{{ INSTRUCTION_KIND_LABELS[instructions.kind] }}</p>
              <div class="mt-2 space-y-1">
                <p v-if="instructions.bank">
                  Bank: <span class="font-medium text-ink">{{ instructions.bank }}</span>
                </p>
                <p v-if="instructions.va_number">
                  No. VA: <span class="font-medium text-ink">{{ instructions.va_number }}</span>
                </p>
                <p v-if="instructions.account_number">
                  No. Rekening:
                  <span class="font-medium text-ink">{{ instructions.account_number }}</span>
                </p>
                <p v-if="instructions.account_name">
                  Atas Nama: <span class="font-medium text-ink">{{ instructions.account_name }}</span>
                </p>
                <p>
                  Jumlah:
                  <span class="font-semibold text-ink">{{ formatRupiah(instructions.amount) }}</span>
                </p>
              </div>
              <img
                v-if="instructions.qr_image"
                :src="assetUrl(instructions.qr_image)"
                alt="Kode QR pembayaran"
                class="mt-3 h-40 w-40 rounded-lg border border-line bg-white object-contain"
              />
              <ol
                v-if="instructions.steps.length > 0"
                class="mt-3 list-decimal space-y-1 pl-5 text-muted"
              >
                <li v-for="(step, index) in instructions.steps" :key="index">{{ step }}</li>
              </ol>
              <p v-if="instructions.expires_at" class="mt-3 text-xs text-warn">
                Batas pembayaran: {{ formatDateTime(instructions.expires_at) }}
              </p>
            </div>
          </template>
          <p v-else class="mt-2 text-sm text-muted">—</p>
        </section>

        <!-- 5. Pengiriman -->
        <section class="card p-5">
          <h2 class="section-title">Pengiriman</h2>
          <template v-if="order.shipping || order.shipment">
            <div v-if="order.shipping" class="mt-3 space-y-1 text-sm">
              <p>
                Layanan:
                <span class="font-medium text-ink">
                  {{ order.shipping.courier }} {{ order.shipping.service }}
                </span>
              </p>
              <p v-if="pricesVisible">
                Ongkos: <span class="font-medium text-ink">
                  {{ formatRupiah(order.shipping.cost) }}
                </span>
              </p>
              <p class="text-muted">Estimasi {{ order.shipping.etd_days }} hari</p>
            </div>
            <div v-if="order.shipment" class="mt-4 space-y-3 text-sm">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="section-title">Resi &amp; Tracking</p>
                <span class="rounded-full bg-teal/10 px-2.5 py-1 text-xs font-semibold text-teal-dark">
                  {{ SHIPMENT_STATUS_LABELS[order.shipment.status] ?? order.shipment.status }}
                </span>
              </div>
              <div class="rounded-xl border border-line bg-paper p-3">
                <p class="text-xs text-muted">No. Resi</p>
                <p v-if="order.shipment.tracking_number" class="font-mono text-base font-bold tracking-wider text-ink">
                  {{ order.shipment.tracking_number }}
                </p>
                <p v-else class="text-sm text-warn">Menunggu resi dari kurir — terisi otomatis lewat Biteship.</p>
              </div>
              <dl v-if="pricesVisible && order.shipment.biteship_price != null" class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-xs">
                <dt class="text-muted">Ongkir dibayar pelanggan</dt>
                <dd class="text-ink">{{ formatRupiah(order.shipping_cost) }}</dd>
                <dt class="text-muted">Ditagih Biteship</dt>
                <dd class="text-ink">
                  {{ formatRupiah(order.shipment.biteship_price) }}
                  <span v-if="selisihOngkir !== null && selisihOngkir < 0" class="font-semibold text-bad">
                    (toko menanggung {{ formatRupiah(-selisihOngkir) }})
                  </span>
                </dd>
              </dl>
              <div class="flex flex-wrap gap-2">
                <button
                  v-if="bisaCetakLabel"
                  type="button"
                  class="btn btn-primary btn-sm"
                  @click="labelModal.open = true"
                >
                  <AppIcon name="document" :size="14" />
                  Cetak Label 100×150
                </button>
                <a
                  v-if="order.shipment.tracking_url"
                  :href="order.shipment.tracking_url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="btn btn-outline btn-sm"
                >Lacak di Biteship ↗</a>
              </div>

              <!-- Riwayat tracking (dari webhook Biteship, terbaru di atas) -->
              <div>
                <p class="mb-2 text-xs font-semibold tracking-wide text-muted uppercase">Riwayat pengiriman</p>
                <ol v-if="trackingEvents.length" class="relative space-y-3 border-l-2 border-line pl-4">
                  <li v-for="(e, i) in trackingEvents" :key="e.occurred_at + e.status" class="relative">
                    <span
                      class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full ring-2 ring-white"
                      :class="i === 0 ? 'bg-teal' : 'bg-line'"
                    />
                    <p class="font-medium" :class="i === 0 ? 'text-ink' : 'text-muted'">{{ e.label }}</p>
                    <p v-if="e.note" class="text-xs text-muted">{{ e.note }}</p>
                    <p class="text-xs text-muted">{{ formatDateTime(e.occurred_at) }}</p>
                  </li>
                </ol>
                <p v-else class="text-xs text-muted">Belum ada update dari kurir.</p>
              </div>
            </div>
          </template>
          <p v-else class="mt-2 text-sm text-muted">Belum ada data pengiriman.</p>
        </section>
      </div>

      <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <!-- 6. Catatan -->
        <section class="card p-5">
          <h2 class="section-title">Catatan</h2>
          <p class="mt-2 text-sm whitespace-pre-line text-ink">{{ order.notes ?? '—' }}</p>
        </section>

        <!-- 7. Riwayat status -->
        <section class="card p-5">
          <h2 class="section-title">Riwayat Status</h2>
          <ol v-if="history.length > 0" class="mt-3 space-y-3">
            <li
              v-for="(entry, index) in history"
              :key="index"
              class="border-b border-line pb-3 last:border-0 last:pb-0"
            >
              <div class="flex flex-wrap items-center gap-2 text-sm">
                <StatusPill :status="entry.to_status" />
                <span v-if="entry.from_status" class="text-muted">
                  dari {{ ORDER_STATUS_LABELS[entry.from_status] ?? entry.from_status }}
                </span>
              </div>
              <p class="mt-1 text-xs text-muted">
                {{ formatDateTime(entry.created_at) }}
                <template v-if="typeof entry.actor === 'string' ? entry.actor : entry.actor?.name">
                  · {{ typeof entry.actor === 'string' ? entry.actor : entry.actor?.name }}
                </template>
              </p>
              <p v-if="entry.note" class="mt-1 text-sm text-ink">{{ entry.note }}</p>
            </li>
          </ol>
          <p v-else class="mt-2 text-sm text-muted">—</p>
        </section>
      </div>

      <!-- Modal: cetak label pengiriman (barcode dari nomor resi) -->
      <UiModal
        :open="labelModal.open"
        title="Label Pengiriman"
        size="lg"
        @close="labelModal.open = false"
      >
        <div class="flex justify-center">
          <div ref="labelEl" class="label-cetak flex h-[150mm] w-[100mm] flex-col overflow-hidden border border-black bg-white p-[4mm] text-black">
            <!-- Kurir & layanan -->
            <div class="flex items-center justify-between gap-2 border-b-2 border-black pb-[2mm]">
              <div class="min-w-0">
                <p class="text-[20pt] leading-none font-extrabold uppercase">
                  {{ order?.shipping?.courier ?? order?.shipment?.courier }}
                </p>
                <p class="mt-[1mm] truncate text-[10pt] font-semibold">{{ order?.shipping?.service ?? order?.shipment?.service }}</p>
              </div>
              <img
                v-if="labelLogoTampil && store?.store_logo_url"
                :src="assetUrl(store.store_logo_url)"
                alt="Logo toko"
                class="h-[14mm] w-auto shrink-0 object-contain"
                @error="labelLogoTampil = false"
              />
              <p v-else class="shrink-0 text-right text-[8pt] leading-tight font-bold uppercase">
                {{ store?.store_name ?? 'Cap Bunga Matahari' }}
              </p>
            </div>

            <!-- Barcode resi -->
            <div class="flex flex-col items-center border-b-2 border-black py-[2mm]">
              <svg ref="barcodeEl" class="h-[16mm] max-w-full"></svg>
              <p class="mt-[1mm] font-mono text-[13pt] font-bold tracking-widest">{{ resi }}</p>
            </div>

            <!-- Penerima (paling besar: yang dibaca kurir) -->
            <div class="border-b border-black py-[2mm]">
              <p class="text-[7pt] font-bold tracking-wider uppercase">Penerima</p>
              <p class="text-[12pt] leading-tight font-bold">{{ order?.address?.recipient }}</p>
              <p class="text-[10pt] font-semibold">{{ order?.address?.phone }}</p>
              <p class="mt-[0.5mm] text-[8.5pt] leading-snug">{{ alamatTujuan }}</p>
            </div>

            <!-- Pengirim -->
            <div class="border-b border-black py-[2mm]">
              <p class="text-[7pt] font-bold tracking-wider uppercase">Pengirim</p>
              <p class="text-[9pt] font-semibold">
                {{ store?.store_name ?? 'Cap Bunga Matahari' }} · {{ store?.store_phone ?? '' }}
              </p>
              <p class="text-[7.5pt] leading-snug">{{ alamatToko }}</p>
            </div>

            <!-- Rincian kiriman -->
            <div class="grid grid-cols-3 gap-[1mm] border-b border-black py-[1.5mm] text-center text-[7.5pt]">
              <div><p class="font-bold uppercase">Berat</p><p>{{ beratLabel }}</p></div>
              <div><p class="font-bold uppercase">Jumlah</p><p>{{ jumlahBarang }} pcs</p></div>
              <div><p class="font-bold uppercase">Ongkir</p><p>{{ formatRupiah(order?.shipping_cost ?? 0) }}</p></div>
            </div>

            <!-- Isi paket -->
            <div class="min-h-0 flex-1 overflow-hidden pt-[1.5mm] text-[7pt] leading-snug">
              <p class="font-bold uppercase">Isi paket</p>
              <p v-for="(item, i) in (order?.items ?? []).slice(0, 6)" :key="i" class="truncate">
                {{ item.quantity }}× {{ item.product_name }}<span v-if="item.size"> ({{ item.size }})</span>
              </p>
              <p v-if="(order?.items?.length ?? 0) > 6" class="italic">+{{ (order?.items?.length ?? 0) - 6 }} barang lainnya</p>
              <p v-if="order?.notes" class="mt-[1mm] truncate"><b>Catatan:</b> {{ order.notes }}</p>
            </div>

            <!-- QR ke website: penerima bisa belanja lagi langsung -->
            <div class="flex items-center gap-[2.5mm] border-t border-black pt-[1.5mm]">
              <div v-if="labelQr" class="label-qr h-[19mm] w-[19mm] shrink-0" v-html="labelQr"></div>
              <div class="min-w-0 flex-1 leading-tight">
                <p class="text-[8pt] font-extrabold">Belanja lagi lebih mudah!</p>
                <p class="text-[7pt]">Scan QR atau kunjungi</p>
                <p class="text-[9pt] font-bold">{{ storefrontHost() }}</p>
                <p class="mt-[1mm] text-[6.5pt] font-semibold">Order {{ order?.order_number }} · Non-COD</p>
              </div>
            </div>
          </div>
        </div>
        <template #footer>
          <button type="button" class="btn btn-ghost" @click="labelModal.open = false">
            Tutup
          </button>
          <button type="button" class="btn btn-primary" @click="cetakLabel">Cetak</button>
        </template>
      </UiModal>

    </template>
  </div>
</template>

<style>
/* Cetak label pengiriman: hanya kartu label yang ikut tercetak,
   ukuran 100×150 mm (stiker label kurir umum). */
#label-print-root {
  display: none;
}
.label-qr svg {
  display: block;
  width: 100%;
  height: 100%;
}
@media print {
  @page {
    size: 100mm 150mm;
    margin: 0;
  }
  html,
  body.printing-label {
    margin: 0 !important;
    padding: 0 !important;
    background: #fff !important;
  }
  body.printing-label > *:not(#label-print-root) {
    display: none !important;
  }
  body.printing-label #label-print-root {
    display: block;
  }
  #label-print-root .label-cetak {
    width: 100mm !important;
    height: 150mm !important;
    border: none !important;
    box-shadow: none !important;
    overflow: hidden;
    page-break-after: avoid;
    break-after: avoid;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
}
</style>
