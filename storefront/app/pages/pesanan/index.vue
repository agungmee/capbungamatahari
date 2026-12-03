<script setup lang="ts">
import type { Order } from '@cbm/shared';
import { formatRupiah, formatDate, ORDER_STATUS_LABELS } from '@cbm/shared';
import { useAuthStore } from '~/stores/auth';

useHead({ title: 'Pesanan Saya — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const auth = useAuthStore();
const orders = ref<Order[]>([]);
const loading = ref(true);
const filter = ref('');

/** Tab ala Shopee — key = filter status (koma untuk gabungan). */
const STATUS_TABS = [
  { key: '', label: 'Semua' },
  { key: 'menunggu_pembayaran', label: 'Belum Dibayar' },
  { key: 'dibayar', label: 'Sudah Dibayar' },
  { key: 'diproses', label: 'Menunggu Dijemput' },
  { key: 'dikirim', label: 'Dikirim' },
  { key: 'selesai', label: 'Selesai' },
  { key: 'dibatalkan,kedaluwarsa', label: 'Dibatalkan' },
];

onMounted(async () => {
  auth.init();
  if (!auth.isAuthenticated) { loading.value = false; return; }
  await load();
  // Auto-update: status berubah lewat webhook Mayar/Biteship atau aksi admin
  // tanpa refresh manual — poll senyap + refresh saat tab kembali aktif.
  pollTimer = setInterval(() => { void load(true); }, 10000);
  document.addEventListener('visibilitychange', onVisible);
});

onUnmounted(() => {
  if (pollTimer) clearInterval(pollTimer);
  document.removeEventListener('visibilitychange', onVisible);
});

let pollTimer: ReturnType<typeof setInterval> | null = null;

function onVisible(): void {
  if (document.visibilityState === 'visible' && auth.isAuthenticated) void load(true);
}

/** @param silent=true memperbarui daftar tanpa skeleton (untuk polling). */
async function load(silent = false): Promise<void> {
  if (!silent) loading.value = true;
  try {
    const { data } = await apiFetch<Order[]>('/me/orders', { query: filter.value ? { status: filter.value } : undefined });
    orders.value = data;
  } catch { if (!silent) orders.value = []; } finally { if (!silent) loading.value = false; }
}

watch(filter, () => { void load(); });

const statusColor: Record<string, string> = {
  menunggu_pembayaran: 'bg-warning/15 text-warning',
  dibayar: 'bg-brand-teal/15 text-brand-teal',
  diproses: 'bg-brand-teal/15 text-brand-teal',
  dikirim: 'bg-pastel-lilac text-ink',
  selesai: 'bg-success/15 text-success',
  dibatalkan: 'bg-danger/15 text-danger',
  kedaluwarsa: 'bg-line text-muted',
};
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Pesanan Saya" />

    <template v-if="!auth.isAuthenticated">
      <EmptyState icon="box" title="Masuk untuk melihat pesanan" description="Silakan login dengan nomor WhatsApp atau email." action-label="Masuk" action-to="/masuk" />
    </template>

    <template v-else>
      <div class="no-scrollbar flex gap-2 overflow-x-auto px-3 py-3">
        <button
          v-for="t in STATUS_TABS"
          :key="t.key"
          class="tap shrink-0 rounded-full border px-3.5 py-1.5 text-[13px]"
          :class="filter === t.key ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-line bg-surface text-ink'"
          @click="filter = t.key"
        >{{ t.label }}</button>
      </div>

      <div v-if="loading" class="space-y-3 p-3"><div v-for="i in 3" :key="i" class="shimmer h-28 rounded-md" /></div>

      <div v-else-if="!orders.length" class="px-3">
        <EmptyState icon="box" title="Belum ada pesanan" description="Pesanan Anda akan muncul di sini." action-label="Belanja sekarang" action-to="/" />
      </div>

      <ul v-else class="space-y-3 p-3">
        <li v-for="o in orders" :key="o.id">
          <NuxtLink :to="`/pesanan/${o.order_number}`" class="tap block rounded-md bg-surface p-3 shadow-card">
            <div class="flex items-center justify-between">
              <span class="text-[12px] text-muted">{{ o.order_number }}</span>
              <span class="rounded-full px-2 py-0.5 text-[11px] font-600" :class="statusColor[o.status] ?? 'bg-line text-muted'">{{ ORDER_STATUS_LABELS[o.status] ?? o.status }}</span>
            </div>
            <div class="mt-2 flex gap-2">
              <img v-for="(it, i) in o.items.slice(0, 3)" :key="i" :src="it.image ?? ''" :alt="it.product_name" class="h-14 aspect-[3/4] rounded-md object-cover" loading="lazy" decoding="async" />
              <div v-if="o.items.length > 3" class="flex h-14 aspect-[3/4] items-center justify-center rounded-md bg-line text-[12px] text-muted">+{{ o.items.length - 3 }}</div>
            </div>
            <div class="mt-2 flex items-center justify-between">
              <span class="text-[12px] text-muted">{{ formatDate(o.created_at) }} · {{ o.items.length }} item</span>
              <span class="heading-font text-[14px] font-700 text-brand-teal">{{ formatRupiah(o.total) }}</span>
            </div>
          </NuxtLink>
        </li>
      </ul>
    </template>
  </div>
</template>
