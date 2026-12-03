<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import type { DashboardSummary } from '@/api/admin-types';
import type { IconName } from '@/components/ui/icons';
import { ApiError, apiGet } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SalesBarChart from '@/components/ui/SalesBarChart.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import { useToastStore } from '@/stores/toast';
import { formatDateTime, formatRupiah } from '@cbm/shared';

const toast = useToastStore();

const summary = ref<DashboardSummary | null>(null);
const loading = ref(true);
const loadError = ref('');

interface StatCard {
  key: string;
  label: string;
  value: string;
  icon: IconName;
  tone: string;
  to?: string;
}

/**
 * Konversi dikirim backend sebagai rasio (0.025) atau persen (2.5);
 * dinormalkan ke persen agar kartu tetap terbaca.
 */
function conversionPercent(rate: number): string {
  const percent = rate <= 1 ? rate * 100 : rate;
  return `${percent.toLocaleString('id-ID', { maximumFractionDigits: 2 })}%`;
}

const cards = computed<StatCard[]>(() => {
  const current = summary.value;
  if (!current) return [];
  const list: StatCard[] = [
    {
      key: 'sales',
      label: 'Penjualan Hari Ini',
      value: formatRupiah(current.today_sales),
      icon: 'banknote',
      tone: 'text-teal',
    },
    {
      key: 'new-orders',
      label: 'Pesanan Baru',
      value: String(current.new_orders),
      icon: 'receipt',
      tone: 'text-ink',
    },
    {
      key: 'pending-shipment',
      label: 'Perlu Dikirim',
      value: String(current.pending_shipment),
      icon: 'truck',
      tone: 'text-ink',
      to: '/pesanan?status=diproses',
    },
    {
      key: 'low-stock',
      label: 'Stok Menipis',
      value: String(current.low_stock),
      icon: 'alert',
      tone: current.low_stock > 0 ? 'text-warn' : 'text-ink',
      to: '/stok?low_stock=1',
    },
  ];
  const rate = current.conversion_rate;
  if (rate !== undefined && rate !== null) {
    list.push({
      key: 'conversion',
      label: 'Konversi',
      value: conversionPercent(rate),
      icon: 'chart',
      tone: 'text-teal',
    });
  }
  return list;
});

const sales7dTotal = computed(() =>
  (summary.value?.sales_7d ?? []).reduce((sum, point) => sum + point.total, 0),
);

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<DashboardSummary>('/admin/dashboard/summary');
    summary.value = data;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat dashboard.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader title="Dashboard" subtitle="Ringkasan operasional toko">
      <template #actions>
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

    <div
      v-else-if="loading"
      class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
      aria-busy="true"
    >
      <div v-for="n in 4" :key="n" class="card p-5">
        <div class="h-3 w-28 animate-pulse rounded bg-line"></div>
        <div class="mt-3 h-7 w-36 animate-pulse rounded bg-line"></div>
      </div>
    </div>

    <template v-else-if="summary">
      <div
        class="grid gap-4"
        :class="cards.length > 4 ? 'sm:grid-cols-2 xl:grid-cols-5' : 'sm:grid-cols-2 xl:grid-cols-4'"
      >
        <div v-for="card in cards" :key="card.key" class="card p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-xs font-medium text-muted">{{ card.label }}</p>
              <p class="mt-2 truncate text-2xl font-semibold" :class="card.tone">
                {{ card.value }}
              </p>
            </div>
            <span
              class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-paper"
              :class="card.tone"
            >
              <AppIcon :name="card.icon" :size="18" />
            </span>
          </div>
          <router-link
            v-if="card.to"
            :to="card.to"
            class="mt-3 inline-flex items-center gap-1 text-xs font-medium text-teal hover:text-teal-dark"
          >
            Lihat detail <AppIcon name="chevron-right" :size="12" />
          </router-link>
        </div>
      </div>

      <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <section class="card p-5 xl:col-span-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="section-title">Penjualan 7 Hari</h2>
            <span class="text-xs text-muted">Total {{ formatRupiah(sales7dTotal) }}</span>
          </div>
          <SalesBarChart v-if="summary.sales_7d.length > 0" :points="summary.sales_7d" class="mt-4" />
          <EmptyState
            v-else
            title="Belum ada data penjualan"
            message="Grafik akan tampil setelah ada pesanan pada 7 hari terakhir."
          />
        </section>

        <section class="card p-5">
          <h2 class="section-title">Pesanan Terbaru</h2>
          <ul v-if="summary.recent_orders.length > 0" class="mt-2 divide-y divide-line">
            <li v-for="order in summary.recent_orders.slice(0, 7)" :key="order.id">
              <router-link
                :to="`/pesanan/${order.id}`"
                class="flex items-center justify-between gap-3 rounded-md px-1 py-2.5 hover:bg-paper"
              >
                <div class="min-w-0">
                  <p class="truncate text-sm font-medium text-ink">{{ order.order_number }}</p>
                  <p class="truncate text-xs text-muted">
                    {{ order.address?.recipient ?? '—' }} · {{ formatDateTime(order.created_at) }}
                  </p>
                </div>
                <StatusPill :status="order.status" class="shrink-0" />
              </router-link>
            </li>
          </ul>
          <EmptyState
            v-else
            title="Belum ada pesanan"
            message="Pesanan terbaru akan muncul di sini."
          />
        </section>
      </div>

      <section class="card mt-5 p-5">
        <h2 class="section-title">Produk Terlaris</h2>
        <div v-if="summary.top_products.length > 0" class="table-wrap mt-3">
          <table class="table">
            <thead>
              <tr>
                <th class="th w-12">#</th>
                <th class="th">Produk</th>
                <th class="th text-right">Terjual</th>
                <th class="th text-right">Pendapatan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(product, index) in summary.top_products.slice(0, 8)" :key="product.name">
                <td class="td text-muted">{{ index + 1 }}</td>
                <td class="td font-medium text-ink">{{ product.name }}</td>
                <td class="td text-right">{{ product.qty }}</td>
                <td class="td text-right">{{ formatRupiah(product.revenue) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <EmptyState
          v-else
          title="Belum ada produk terlaris"
          message="Produk dengan penjualan tertinggi akan tampil di sini."
        />
      </section>
    </template>

    <div v-else class="card">
      <SkeletonRows :rows="6" :cols="4" />
    </div>
  </div>
</template>
