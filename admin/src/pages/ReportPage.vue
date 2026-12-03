<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';

import type { ReportGroupBy, ReportResponse } from '@/api/admin-types';
import { ApiError, apiDownload, apiGet } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import { useToastStore } from '@/stores/toast';
import { formatDateTime, formatRupiah } from '@cbm/shared';

const toast = useToastStore();

const GROUP_OPTIONS: { key: ReportGroupBy; label: string }[] = [
  { key: 'day', label: 'Hari' },
  { key: 'product', label: 'Produk' },
  { key: 'category', label: 'Kategori' },
  { key: 'payment', label: 'Metode Bayar' },
];

/** Peta label kolom respons laporan; key tak dikenal di-humanize. */
const COLUMN_LABELS: Record<string, string> = {
  date: 'Tanggal',
  day: 'Tanggal',
  product: 'Produk',
  product_name: 'Produk',
  name: 'Produk',
  category: 'Kategori',
  payment: 'Metode Bayar',
  payment_method: 'Metode Bayar',
  method: 'Metode Bayar',
  orders: 'Pesanan',
  count: 'Jumlah',
  qty: 'Qty',
  quantity: 'Qty',
  revenue: 'Pendapatan',
  total: 'Total',
  subtotal: 'Subtotal',
  discount: 'Diskon',
  shipping: 'Ongkir',
};

/** Kolom identitas (dimensi) selalu tampil sebelum kolom angka. */
const IDENTITY_KEYS = new Set([
  'date',
  'day',
  'product',
  'product_name',
  'name',
  'category',
  'payment',
  'payment_method',
  'method',
]);

const MONEY_KEY = /revenue|total|amount|value|sub/i;

/** Tanggal ISO (YYYY-MM-DD) versi lokal; hari ke-0 = hari ini. */
function isoDaysAgo(days: number): string {
  const date = new Date();
  date.setDate(date.getDate() - days);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

const from = ref(isoDaysAgo(30));
const to = ref(isoDaysAgo(0));
const groupBy = ref<ReportGroupBy>('day');
const report = ref<ReportResponse | null>(null);
const loading = ref(true);
const exporting = ref(false);
const loadError = ref('');
const errors = reactive({ from: '', to: '' });

/** Filter detail status bayar — "Semua" = lunas + menunggu bayar. */
const paymentStatus = ref<'paid' | 'unpaid' | 'all'>('paid');
const PAYMENT_STATUS_OPTIONS: { key: 'paid' | 'unpaid' | 'all'; label: string }[] = [
  { key: 'paid', label: 'Sudah Dibayar' },
  { key: 'unpaid', label: 'Belum Dibayar' },
  { key: 'all', label: 'Semua' },
];

function validate(): boolean {
  errors.from = '';
  errors.to = '';
  if (!from.value) errors.from = 'Tanggal mulai wajib diisi.';
  if (!to.value) errors.to = 'Tanggal selesai wajib diisi.';
  if (from.value && to.value && from.value > to.value) {
    errors.from = 'Tanggal mulai harus sebelum tanggal selesai';
  }
  return errors.from === '' && errors.to === '';
}

async function load(): Promise<void> {
  if (!validate()) return;
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<ReportResponse>('/admin/reports/sales', {
      from: from.value,
      to: to.value,
      group_by: groupBy.value,
      payment_status: paymentStatus.value,
    });
    report.value = data;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat laporan penjualan.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

async function exportCsv(): Promise<void> {
  if (!validate()) return;
  exporting.value = true;
  try {
    await apiDownload('/admin/reports/sales', {
      from: from.value,
      to: to.value,
      group_by: groupBy.value,
      payment_status: paymentStatus.value,
      format: 'csv',
    });
    toast.push('Laporan CSV berhasil diunduh', 'success');
  } catch (error) {
    toast.push(
      error instanceof ApiError ? error.message : 'Gagal mengunduh laporan penjualan.',
      'error',
    );
  } finally {
    exporting.value = false;
  }
}

watch([from, to, groupBy, paymentStatus], () => {
  void load();
});

onMounted(() => {
  void load();
});

/** Kolom = identitas dulu (ikut urutan key), lalu angka; key totals di luar baris ikut sebagai kolom. */
const columns = computed<string[]>(() => {
  const first = report.value?.rows[0];
  if (!first) return [];
  const keys = Object.keys(first);
  const identity = keys.filter((key) => isIdentityColumn(key, first[key] ?? null));
  const numbers = keys.filter((key) => !identity.includes(key));
  const totalsOnly = Object.entries(report.value?.totals ?? {})
    .filter(([key, value]) => typeof value === 'number' && !keys.includes(key))
    .map(([key]) => key);
  return [...identity, ...numbers, ...totalsOnly];
});

const bodyColumns = computed<string[]>(() => columns.value.slice(1));

const hasTotals = computed(() =>
  Object.values(report.value?.totals ?? {}).some((value) => typeof value === 'number'),
);

function isIdentityColumn(key: string, value: string | number | null): boolean {
  if (IDENTITY_KEYS.has(key)) return true;
  if (typeof value !== 'string') return false;
  const trimmed = value.trim();
  return trimmed === '' || Number.isNaN(Number(trimmed));
}

function columnLabel(key: string): string {
  const mapped = COLUMN_LABELS[key];
  if (mapped) return mapped;
  const spaced = key.replace(/[_-]+/g, ' ');
  return spaced.charAt(0).toUpperCase() + spaced.slice(1);
}

function cellText(key: string, value: string | number | null | undefined): string {
  if (value === null || value === undefined) return '-';
  if (typeof value === 'number') {
    return MONEY_KEY.test(key) ? formatRupiah(value) : value.toLocaleString('id-ID');
  }
  if (key === 'date' || key.endsWith('_at')) return formatDateTime(value);
  return value;
}

function totalCellText(key: string): string {
  const value = report.value?.totals?.[key];
  return typeof value === 'number' ? cellText(key, value) : '';
}
</script>

<template>
  <div>
    <PageHeader title="Laporan Penjualan" subtitle="Penjualan per periode, produk, kategori, atau metode bayar">
      <template #actions>
        <button
          type="button"
          class="btn btn-outline"
          :disabled="exporting || loading"
          @click="exportCsv"
        >
          <AppIcon name="download" :size="16" />
          Ekspor CSV
        </button>
      </template>
    </PageHeader>

    <div class="card p-5">
      <!-- Dua tanggal satu baris di mobile; Kelompokkan + Status bayar
           (dropdown) satu baris berdua. -->
      <div class="flex flex-wrap items-end gap-3">
        <FormField label="Dari" required :error="errors.from" class="min-w-0 flex-1 basis-[calc(50%-0.375rem)] sm:basis-auto sm:w-44">
          <input
            v-model="from"
            type="date"
            class="input"
            :class="{ 'input-err': errors.from }"
          />
        </FormField>
        <FormField label="Sampai" required :error="errors.to" class="min-w-0 flex-1 basis-[calc(50%-0.375rem)] sm:basis-auto sm:w-44">
          <input
            v-model="to"
            type="date"
            class="input"
            :class="{ 'input-err': errors.to }"
          />
        </FormField>
        <FormField label="Kelompokkan" class="min-w-0 flex-1 basis-[calc(50%-0.375rem)] sm:basis-auto sm:w-44">
          <select v-model="groupBy" class="select">
            <option v-for="opt in GROUP_OPTIONS" :key="opt.key" :value="opt.key">
              {{ opt.label }}
            </option>
          </select>
        </FormField>
        <FormField label="Status bayar" class="min-w-0 flex-1 basis-[calc(50%-0.375rem)] sm:basis-auto sm:w-44">
          <select v-model="paymentStatus" class="select" aria-label="Status bayar">
            <option v-for="opt in PAYMENT_STATUS_OPTIONS" :key="opt.key" :value="opt.key">
              {{ opt.label }}
            </option>
          </select>
        </FormField>
      </div>
    </div>

    <!-- Pemisah status bayar: dua kartu terpisah (lunas vs belum) —
         urutan & label jelas di mobile, tidak bergantung warna saja. -->
    <div v-if="report?.summary" class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
      <div class="card border-l-4 border-l-brand-teal p-4">
        <div class="flex items-center gap-2">
          <AppIcon name="check" :size="16" class="text-brand-teal" />
          <p class="text-[13px] font-700 text-ink">Sudah Dibayar</p>
          <span class="ml-auto rounded-full bg-brand-teal/15 px-2 py-0.5 text-[11px] font-700 text-brand-teal">
            LUNAS
          </span>
        </div>
        <p class="mt-2 text-[22px] font-700 tabular-nums text-ink">
          {{ formatRupiah(report.summary.paid.total) }}
        </p>
        <p class="text-[13px] text-muted">{{ report.summary.paid.orders }} pesanan masuk periode ini</p>
      </div>
      <div class="card border-l-4 border-l-warning p-4">
        <div class="flex items-center gap-2">
          <AppIcon name="calendar" :size="16" class="text-warning" />
          <p class="text-[13px] font-700 text-ink">Belum Dibayar</p>
          <span class="ml-auto rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-700 text-warning">
            MENUNGGU BAYAR
          </span>
        </div>
        <p class="mt-2 text-[22px] font-700 tabular-nums text-ink">
          {{ formatRupiah(report.summary.unpaid.total) }}
        </p>
        <p class="text-[13px] text-muted">{{ report.summary.unpaid.orders }} pesanan menunggu pembayaran</p>
      </div>
    </div>

    <div
      v-if="loadError && !loading"
      class="card mt-5 flex flex-col items-center gap-3 p-8 text-center"
    >
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else-if="loading" class="card mt-5" aria-busy="true">
      <SkeletonRows :rows="8" :cols="columns.length || 5" />
    </div>

    <div v-else-if="report && report.rows.length === 0" class="card mt-5">
      <EmptyState
        title="Tidak ada data pada rentang ini"
        message="Coba ubah rentang tanggal atau cara pengelompokan."
      />
    </div>

    <div v-else-if="report" class="card mt-5">
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th v-for="col in columns" :key="col" class="th">{{ columnLabel(col) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in report.rows" :key="index">
              <td v-for="col in columns" :key="col" class="td">{{ cellText(col, row[col]) }}</td>
            </tr>
          </tbody>
          <tfoot v-if="hasTotals">
            <tr>
              <td class="td bg-paper font-semibold text-ink">Total</td>
              <td
                v-for="col in bodyColumns"
                :key="col"
                class="td bg-paper font-semibold text-ink"
              >
                {{ totalCellText(col) }}
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    <div v-else class="card mt-5">
      <SkeletonRows :rows="8" :cols="5" />
    </div>
  </div>
</template>
