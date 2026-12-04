<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import JsBarcode from 'jsbarcode';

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
import { ORDER_STATUS_LABELS, PAYMENT_LABELS, formatDateTime, formatRupiah } from '@cbm/shared';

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

// --- Cetak label pengiriman (tersedia saat resi sudah terbit: status
// Menunggu Dijemput / Dikirim). Barcode Code128 dari nomor resi. ---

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
  return !!current?.shipment?.tracking_number && ['diproses', 'dikirim'].includes(current.status);
});

const alamatTujuan = computed(() => {
  const a = order.value?.address;
  if (!a) return '—';
  return [a.detail, a.district, a.city, a.province, a.postal_code].filter(Boolean).join(', ');
});

const alamatToko = computed(() => {
  const s = store.value;
  if (!s) return '';
  const alamat = [s.store_address, s.store_city, s.store_province].filter(Boolean).join(', ');
  const kodePos = (s.store_postal_code ?? '').trim();
  // Hindari kode pos ganda bila sudah tercantum di alamat.
  return kodePos && !alamat.endsWith(kodePos) ? `${alamat} ${kodePos}` : alamat;
});

const jumlahBarang = computed(() =>
  (order.value?.items ?? []).reduce((sum, item) => sum + item.quantity, 0),
);

watch(
  () => labelModal.open,
  async (open) => {
    if (!open || !resi.value) return;
    await nextTick();
    if (!barcodeEl.value) return;
    try {
      JsBarcode(barcodeEl.value, resi.value, {
        format: 'CODE128',
        displayValue: false,
        margin: 0,
        height: 44,
        width: 2,
      });
    } catch {
      // Nomor di luar charset Code128 — label tetap tercetak tanpa barcode.
    }
  },
);

function cetakLabel() {
  window.print();
}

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
            <div v-if="order.shipment" class="mt-4 space-y-1 text-sm">
              <p class="section-title">Resi</p>
              <p>
                No. Resi:
                <span class="font-medium text-ink">
                  {{ order.shipment.tracking_number ?? '—' }}
                </span>
              </p>
              <p>
                Status resi: <span class="font-medium text-ink">{{ order.shipment.status }}</span>
              </p>
              <p v-if="order.shipment.shipped_at" class="text-muted">
                Dikirim {{ formatDateTime(order.shipment.shipped_at) }}
              </p>
              <p v-if="order.shipment.tracking_url" class="pt-1">
                <a
                  :href="order.shipment.tracking_url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="inline-flex items-center gap-1 font-medium text-blue-600 hover:underline"
                >
                  Lacak paket di Biteship
                  <span aria-hidden="true">↗</span>
                </a>
              </p>
              <button
                v-if="bisaCetakLabel"
                type="button"
                class="btn btn-outline btn-sm mt-3"
                @click="labelModal.open = true"
              >
                <AppIcon name="document" :size="14" />
                Cetak Label
              </button>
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
          <div class="label-cetak w-[100mm] border border-ink bg-white p-4 text-black">
            <div class="flex items-start justify-between border-b-2 border-black pb-2">
              <div>
                <p class="text-lg font-bold uppercase tracking-wide">
                  {{ order?.shipping?.courier ?? order?.shipment?.courier }}
                </p>
                <p class="text-sm">{{ order?.shipping?.service ?? order?.shipment?.service }}</p>
              </div>
              <p v-if="labelLogoTampil" class="shrink-0">
                <img
                  :src="assetUrl('/storage/brand/label-logo.png')"
                  alt="Logo Cap Bunga Matahari"
                  class="ml-auto h-[13mm] w-auto object-contain"
                  @error="labelLogoTampil = false"
                />
              </p>
              <p v-else class="text-right text-xs leading-tight font-semibold uppercase">
                Cap Bunga<br />Bumbu &amp; Rempah Nusantara
              </p>
            </div>
            <div class="mt-2">
              <p class="text-[10px] font-semibold uppercase">Dari</p>
              <p class="text-sm font-medium">
                {{ store?.store_name ?? 'Cap Bunga Matahari' }}
              </p>
              <p class="text-xs">{{ store?.store_phone ?? '' }}</p>
              <p class="text-xs">{{ alamatToko }}</p>
            </div>
            <div class="mt-2 border-t border-black pt-2">
              <p class="text-[10px] font-semibold uppercase">Kepada</p>
              <p class="text-sm font-medium">{{ order?.address?.recipient }}</p>
              <p class="text-xs">{{ order?.address?.phone }}</p>
              <p class="text-xs">{{ alamatTujuan }}</p>
            </div>
            <div class="mt-3 flex flex-col items-center border-t border-black pt-2">
              <svg ref="barcodeEl" class="h-12"></svg>
              <p class="mt-1 font-mono text-base font-bold tracking-widest">{{ resi }}</p>
              <p class="mt-1 text-[10px] font-semibold uppercase">
                {{ jumlahBarang }} barang · Order {{ order?.order_number }}
              </p>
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
@media print {
  body * {
    visibility: hidden !important;
  }
  .label-cetak,
  .label-cetak * {
    visibility: visible !important;
  }
  .label-cetak {
    position: fixed;
    left: 0;
    top: 0;
    border: none !important;
    box-shadow: none !important;
  }
  @page {
    size: 100mm 150mm;
    margin: 0;
  }
}
</style>
