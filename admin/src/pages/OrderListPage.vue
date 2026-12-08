<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';

import type { Meta } from '@cbm/shared';
import type { AdminOrder } from '@/api/admin-types';
import { ApiError, apiGet, apiPost } from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { canProcessOrders, canSeePrices } from '@/utils/rbac';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import PaginationNav from '@/components/ui/PaginationNav.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import ReorderCardModal from '@/components/orders/ReorderCardModal.vue';
import { PAYMENT_LABELS, formatDateTime, formatRupiah, SHIPMENT_STATUS_LABELS } from '@cbm/shared';

const route = useRoute();
const kartuOpen = ref(false);
const auth = useAuthStore();
const toast = useToastStore();
const confirm = useConfirmStore();

const role = computed(() => auth.user?.role ?? null);
const pricesVisible = computed(() => canSeePrices(role.value));
// Satu-satunya aksi manual: proses pesanan dibayar (booking resi otomatis).
const canProcess = computed(() => canProcessOrders(role.value));

function queryValue(key: string): string {
  const value = route.query[key];
  return typeof value === 'string' ? value : '';
}

/** Tab ala Shopee (konsisten dgn halaman Pesanan Saya pelanggan). */
const STATUS_TABS = [
  { key: '', label: 'Semua' },
  // Bukti transfer/QRIS sudah diunggah, menunggu dicek admin.
  { key: 'verifikasi', label: 'Perlu Verifikasi' },
  { key: 'menunggu_pembayaran', label: 'Belum Dibayar' },
  { key: 'dibayar', label: 'Sudah Dibayar' },
  { key: 'diproses', label: 'Menunggu Dijemput' },
  { key: 'dikirim', label: 'Dikirim' },
  { key: 'selesai', label: 'Selesai' },
  { key: 'dibatalkan,kedaluwarsa', label: 'Dibatalkan' },
];

const initialStatus = queryValue('status');
const initialPayment = queryValue('payment');
const initialPage = Number(queryValue('page'));

const filters = ref({
  status: STATUS_TABS.some((t) => t.key === initialStatus) ? initialStatus : '',
  date_from: queryValue('date_from'),
  date_to: queryValue('date_to'),
  payment: initialPayment in PAYMENT_LABELS ? initialPayment : '',
  courier: queryValue('courier'),
});

const orders = ref<AdminOrder[]>([]);
const pagination = ref<Meta | undefined>(undefined);
const page = ref(Number.isInteger(initialPage) && initialPage >= 1 ? initialPage : 1);
const loading = ref(true);
const loadError = ref('');

// Jumlah pesanan per tab status (badge penghitung) — diambil dari
// GET /admin/orders/counts, direfresh setiap kali daftar dimuat ulang.
const counts = ref<Record<string, number>>({});

async function loadCounts(): Promise<void> {
  try {
    const { data } = await apiGet<Record<string, number>>('/admin/orders/counts');
    counts.value = data;
  } catch {
    // Badge gagal muat bukan kegagalan halaman — daftar pesanan tetap tampil.
  }
}

// perlu_verifikasi adalah bagian dari menunggu_pembayaran — jangan dihitung dua kali.
const totalSemua = computed(() =>
  Object.entries(counts.value)
    .filter(([key]) => key !== 'perlu_verifikasi')
    .reduce((sum, [, n]) => sum + (n || 0), 0),
);

function tabCount(key: string): number {
  if (key === '') return totalSemua.value;
  // Tab "Dibatalkan" memakai filter 'dibatalkan,kedaluwarsa'; endpoint counts
  // menyatukannya di satu kunci 'dibatalkan'.
  if (key === 'verifikasi') return counts.value.perlu_verifikasi ?? 0;
  const kunci = key === 'dibatalkan,kedaluwarsa' ? 'dibatalkan' : key;
  return counts.value[kunci] ?? 0;
}

const selected = ref<number[]>([]);
const bulkBusy = ref(false);

const lastPage = computed(() => pagination.value?.last_page ?? 1);
const total = computed(() => pagination.value?.total);

const selectableIds = computed(() =>
  orders.value.filter((order) => order.status === 'dibayar').map((order) => order.id),
);
const allSelected = computed(
  () =>
    selectableIds.value.length > 0 &&
    selectableIds.value.every((id) => selected.value.includes(id)),
);

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    const { data, meta } = await apiGet<AdminOrder[]>('/admin/orders', {
      status: filters.value.status === 'verifikasi' ? 'menunggu_pembayaran' : filters.value.status || undefined,
      payment_status: filters.value.status === 'verifikasi' ? 'awaiting_verification' : undefined,
      date_from: filters.value.date_from || undefined,
      date_to: filters.value.date_to || undefined,
      payment: filters.value.payment || undefined,
      courier: filters.value.courier || undefined,
      page: page.value,
    });
    orders.value = data;
    pagination.value = meta;
    selected.value = [];
    loadCounts();
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat daftar pesanan.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

function onFilterChange() {
  page.value = 1;
  load();
}

function setTab(key: string): void {
  if (filters.value.status === key) return;
  filters.value.status = key;
  onFilterChange();
}

let courierTimer: ReturnType<typeof setTimeout> | undefined;

function onCourierInput() {
  if (courierTimer !== undefined) clearTimeout(courierTimer);
  courierTimer = setTimeout(() => {
    courierTimer = undefined;
    onFilterChange();
  }, 300);
}

onUnmounted(() => {
  if (courierTimer !== undefined) clearTimeout(courierTimer);
});

function resetFilters() {
  filters.value = { status: '', date_from: '', date_to: '', payment: '', courier: '' };
  if (courierTimer !== undefined) {
    clearTimeout(courierTimer);
    courierTimer = undefined;
  }
  onFilterChange();
}

function goToPage(next: number) {
  page.value = next;
  load();
}

function toggleAll(event: Event) {
  const checked = (event.target as HTMLInputElement).checked;
  selected.value = checked ? [...selectableIds.value] : [];
}

function toggleOne(id: number, event: Event) {
  const checked = (event.target as HTMLInputElement).checked;
  selected.value = checked ? [...selected.value, id] : selected.value.filter((v) => v !== id);
}

/**
 * Aksi manual tunggal: "Proses" memesan pengiriman di Biteship otomatis
 * (resi & lacak terisi sendiri); status selanjutnya dituntun webhook —
 * kurir menjemput → Dikirim, paket sampai → Selesai.
 */
async function bulkMarkProcessed() {
  const ids = [...selected.value];
  if (ids.length === 0 || bulkBusy.value) return;
  const approved = await confirm.ask({
    title: `Proses ${ids.length} pesanan?`,
    message:
      'Pesanan diproses dan pengiriman dipesan otomatis di Biteship — resi (nomor lacak) terbit sendiri, lalu status dituntun otomatis sampai selesai.',
  });
  if (!approved) return;
  bulkBusy.value = true;
  let done = 0;
  let failed = 0;
  let pesanGagal = '';
  try {
    for (const id of ids) {
      try {
        await apiPost<unknown>(`/admin/orders/${id}/process`);
        done += 1;
      } catch (error) {
        failed += 1;
        pesanGagal = error instanceof ApiError ? error.message : 'Gagal memproses.';
      }
    }
    if (failed === 0) toast.push(`${done} pesanan diproses — pengiriman dibooking, resi terbit`, 'success');
    else toast.push(`${done} berhasil, ${failed} gagal: ${pesanGagal}`, 'error');
  } finally {
    bulkBusy.value = false;
    selected.value = [];
    await load();
  }
}

const prosesBusy = ref<number | null>(null);

async function prosesOrder(order: AdminOrder) {
  if (prosesBusy.value !== null) return;
  prosesBusy.value = order.id;
  try {
    const { data } = await apiPost<AdminOrder>(`/admin/orders/${order.id}/process`);
    const resi = data?.shipment?.tracking_number;
    toast.push(
      resi ? `${order.order_number} diproses — resi ${resi} sudah terbit` : `${order.order_number} diproses`,
      'success',
    );
    await load();
  } catch (error) {
    toast.push(
      error instanceof ApiError ? error.message : `Gagal memproses ${order.order_number}.`,
      'error',
    );
  } finally {
    prosesBusy.value = null;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader title="Pesanan" subtitle="Kelola pesanan masuk dan status pengirimannya">
      <template #actions>
        <button type="button" class="btn btn-outline" @click="kartuOpen = true">
          <AppIcon name="document" :size="16" />
          Kartu Belanja Lagi
        </button>
        <button type="button" class="btn btn-outline" :disabled="loading" @click="load">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
      </template>
    </PageHeader>

    <!-- Tab status ala Shopee — filter utama; filter lanjutan di bawah -->
    <div class="no-scrollbar mb-3 flex gap-2 overflow-x-auto">
      <button
        v-for="t in STATUS_TABS"
        :key="t.key"
        type="button"
        class="flex shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-[13px]"
        :class="filters.status === t.key ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-line bg-surface text-ink'"
        @click="setTab(t.key)"
      >
        {{ t.label }}
        <span
          class="min-w-5 rounded-full px-1.5 py-px text-center text-[11px] font-medium leading-4"
          :class="filters.status === t.key
            ? 'bg-blue-600 text-white'
            : t.key === 'verifikasi' && tabCount(t.key) > 0 ? 'bg-amber-500 text-white' : 'bg-slate-200 text-slate-700'"
        >{{ tabCount(t.key) }}</span>
      </button>
    </div>

    <div class="card mb-4 p-4">
      <div class="flex flex-wrap items-end gap-3">
        <FormField label="Dari tanggal" class="w-44">
          <input v-model="filters.date_from" type="date" class="input" @change="onFilterChange" />
        </FormField>
        <FormField label="Sampai tanggal" class="w-44">
          <input v-model="filters.date_to" type="date" class="input" @change="onFilterChange" />
        </FormField>
        <FormField label="Metode bayar" class="w-52">
          <select v-model="filters.payment" class="select" @change="onFilterChange">
            <option value="">Semua metode</option>
            <option v-for="(label, key) in PAYMENT_LABELS" :key="key" :value="key">
              {{ label }}
            </option>
          </select>
        </FormField>
        <FormField label="Ekspedisi" class="w-44">
          <input
            v-model="filters.courier"
            type="text"
            class="input"
            placeholder="JNE, J&amp;T, SiCepat…"
            @input="onCourierInput"
          />
        </FormField>
        <button type="button" class="btn btn-ghost" @click="resetFilters">Reset filter</button>
      </div>
    </div>

    <div v-if="canProcess" class="mb-4 flex flex-wrap items-center gap-3">
      <button
        type="button"
        class="btn btn-primary"
        :disabled="selected.length === 0 || bulkBusy"
        @click="bulkMarkProcessed"
      >
        <AppIcon v-if="bulkBusy" name="refresh" :size="16" class="animate-spin" />
        Tandai Diproses ({{ selected.length }})
      </button>
      <span class="text-xs text-muted">Hanya pesanan berstatus Dibayar yang dapat dipilih.</span>
    </div>

    <div v-if="loadError && !loading" class="card flex flex-col items-center gap-3 p-8 text-center">
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else class="card">
      <SkeletonRows v-if="loading" :rows="6" :cols="canProcess ? 8 : 7" />
      <EmptyState
        v-else-if="orders.length === 0"
        title="Belum ada pesanan"
        message="Pesanan yang cocok dengan filter akan tampil di sini."
        icon="receipt"
      />
      <template v-else>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th v-if="canProcess" class="th w-10">
                  <input
                    type="checkbox"
                    :checked="allSelected"
                    :disabled="selectableIds.length === 0"
                    aria-label="Pilih semua pesanan berstatus Dibayar"
                    @change="toggleAll"
                  />
                </th>
                <th class="th">No. Pesanan</th>
                <th class="th">Tanggal</th>
                <th class="th">Pelanggan</th>
                <th class="th">Metode Bayar</th>
                <th class="th">Ekspedisi / Resi</th>
                <th class="th">Status</th>
                <th v-if="pricesVisible" class="th">Total</th>
                <th class="th sticky-aksi text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="order in orders" :key="order.id">
                <td v-if="canProcess" class="td">
                  <input
                    type="checkbox"
                    :checked="selected.includes(order.id)"
                    :disabled="order.status !== 'dibayar'"
                    :aria-label="`Pilih pesanan ${order.order_number}`"
                    @change="toggleOne(order.id, $event)"
                  />
                </td>
                <td class="td font-medium whitespace-nowrap text-ink">
                  {{ order.order_number }}
                </td>
                <td class="td whitespace-nowrap text-muted">{{ formatDateTime(order.created_at) }}</td>
                <td class="td">
                  {{ order.customer?.name ?? order.address?.recipient ?? '—' }}
                </td>
                <td class="td">
                  {{ order.payment ? (PAYMENT_LABELS[order.payment.method] ?? '—') : '—' }}
                </td>
                <td class="td">
                  <p class="whitespace-nowrap">
                    {{
                      order.shipping
                        ? `${order.shipping.courier} ${order.shipping.service}`
                        : order.shipment?.courier ?? '—'
                    }}
                  </p>
                  <template v-if="order.shipment">
                    <p v-if="order.shipment.tracking_number" class="font-mono text-xs font-semibold text-ink">
                      {{ order.shipment.tracking_number }}
                    </p>
                    <p v-else class="text-xs text-warn">Menunggu resi</p>
                    <p class="text-[11px] text-muted">
                      {{ SHIPMENT_STATUS_LABELS[order.shipment.status] ?? order.shipment.status }}
                    </p>
                  </template>
                </td>
                <td class="td">
                  <div class="flex flex-col items-start gap-1">
                    <StatusPill :status="order.status" />
                    <span
                      v-if="order.status === 'menunggu_pembayaran' && order.payment?.status === 'awaiting_verification'"
                      class="rounded-full bg-teal/15 px-2 py-0.5 text-[11px] font-semibold text-teal-dark"
                    >Bukti masuk</span>
                  </div>
                </td>
                <td v-if="pricesVisible" class="td whitespace-nowrap">
                  {{ formatRupiah(order.total) }}
                </td>
                <td class="td sticky-aksi bg-white text-right">
                  <div class="flex items-center justify-end gap-2">
                    <button
                      v-if="canProcess && order.status === 'dibayar'"
                      type="button"
                      class="btn btn-primary btn-sm"
                      :disabled="prosesBusy !== null"
                      @click="prosesOrder(order)"
                    >
                      <AppIcon
                        v-if="prosesBusy === order.id"
                        name="refresh"
                        :size="14"
                        class="animate-spin"
                      />
                      Proses
                    </button>
                    <router-link :to="`/pesanan/${order.id}`" class="btn btn-outline btn-sm">
                      Detail
                    </router-link>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <PaginationNav :page="page" :last-page="lastPage" :total="total" @change="goToPage" />
      </template>
    </div>

    <ReorderCardModal :open="kartuOpen" @close="kartuOpen = false" />
  </div>
</template>

<style scoped>
/* Kolom Aksi menempel di kanan saat tabel di-scroll horizontal. */
.sticky-aksi {
  position: sticky;
  right: 0;
  z-index: 1;
  box-shadow: inset 1px 0 0 var(--color-line), -8px 0 12px -10px rgb(0 0 0 / 0.25);
}
</style>
