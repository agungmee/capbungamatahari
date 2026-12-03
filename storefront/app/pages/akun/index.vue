<script setup lang="ts">
import { ORDER_STATUS_LABELS } from '@cbm/shared';
import type { Order } from '@cbm/shared';
import { useAuthStore } from '~/stores/auth';

useHead({ title: 'Akun — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const auth = useAuthStore();
const recentOrders = ref<Order[]>([]);
const wishCount = ref(0);
const wish = useWishlistStore();

onMounted(async () => {
  auth.init();
  wish.init();
  wishCount.value = wish.ids.length;
  if (auth.isAuthenticated) {
    await auth.fetchMe();
    try {
      const { data } = await apiFetch<Order[]>('/me/orders', { query: { per_page: 3 } });
      recentOrders.value = data.slice(0, 3);
    } catch { recentOrders.value = []; }
  }
});

const shortcuts = [
  { to: '/akun/alamat', label: 'Alamat', icon: 'map' },
  { to: '/wishlist', label: 'Wishlist', icon: 'heart' },
  { to: '/pesanan', label: 'Pesanan', icon: 'box' },
  { to: '/panduan-simpan', label: 'Panduan Simpan', icon: 'ruler' },
];

function logout() {
  auth.logout();
  useToastStore().info('Anda telah keluar');
}
</script>

<template>
  <div class="pb-24">
    <AppHeader title="Akun" :back="true" />

    <template v-if="!auth.isAuthenticated">
      <div class="m-3 rounded-md bg-surface p-6 text-center shadow-card">
        <BrandLogo :size="56" class="mx-auto" />
        <h2 class="heading-font mt-3 text-[17px] font-700 text-ink">Selamat datang di Cap Bunga Matahari</h2>
        <p class="mt-1 text-[13px] text-muted">Masuk untuk melacak pesanan, alamat, dan wishlist Anda.</p>
        <NuxtLink to="/masuk" class="tap mt-4 block rounded-full bg-brand-teal py-3 text-[15px] font-700 text-white">Masuk / Daftar</NuxtLink>
      </div>
    </template>

    <template v-else>
      <div class="m-3 flex items-center gap-3 rounded-md bg-brand-yellow/40 p-4">
        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-brand-teal text-[18px] font-700 text-white">{{ auth.user?.name?.charAt(0).toUpperCase() ?? 'U' }}</span>
        <div class="min-w-0">
          <p class="heading-font truncate text-[16px] font-700 text-ink">{{ auth.user?.name }}</p>
          <p class="truncate text-[12px] text-muted">{{ auth.user?.phone ?? auth.user?.email }}</p>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3 px-3">
        <NuxtLink v-for="s in shortcuts" :key="s.to" :to="s.to" class="tap flex items-center gap-3 rounded-md bg-surface p-3 shadow-card">
          <span class="flex h-10 w-10 items-center justify-center rounded-full bg-pastel-mint/40">
            <svg v-if="s.icon === 'map'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></svg>
            <svg v-else-if="s.icon === 'heart'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
            <svg v-else-if="s.icon === 'box'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" /></svg>
            <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18" /><path d="M7 14l4-4 4 4 5-6" /></svg>
          </span>
          <span class="text-[13px] font-600 text-ink">{{ s.label }}</span>
          <span v-if="s.to === '/wishlist'" class="ml-auto text-[12px] text-muted">{{ wishCount }}</span>
        </NuxtLink>
      </div>

      <div class="mx-3 mt-3 rounded-md bg-surface p-3 shadow-card">
        <div class="mb-2 flex items-center justify-between">
          <h2 class="heading-font text-[14px] font-700 text-ink">Pesanan Terbaru</h2>
          <NuxtLink to="/pesanan" class="text-[12px] font-600 text-brand-teal">Semua</NuxtLink>
        </div>
        <p v-if="!recentOrders.length" class="py-3 text-center text-[13px] text-muted">Belum ada pesanan</p>
        <ul v-else class="divide-y divide-line">
          <li v-for="o in recentOrders" :key="o.id">
            <NuxtLink :to="`/pesanan/${o.order_number}`" class="flex items-center justify-between py-2.5">
              <span class="text-[12px] text-muted">{{ o.order_number }}<br />{{ ORDER_STATUS_LABELS[o.status] }}</span>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6B7B7C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6" /></svg>
            </NuxtLink>
          </li>
        </ul>
      </div>

      <div class="mx-3 mt-4">
        <button class="tap w-full rounded-full border border-line py-3 text-[14px] font-600 text-danger" @click="logout">Keluar</button>
      </div>
    </template>
  </div>
</template>
