<script setup lang="ts">
import { useCartStore } from '~/stores/cart';

const route = useRoute();
const cart = useCartStore();

const items = [
  { to: '/', label: 'Home', icon: 'home' },
  { to: '/kategori', label: 'Kategori', icon: 'kategori' },
  { to: '/keranjang', label: 'Keranjang', icon: 'keranjang' },
  { to: '/akun', label: 'Akun', icon: 'akun' },
];

function isActive(to: string): boolean {
  if (to === '/') return route.path === '/';
  return route.path.startsWith(to);
}
</script>

<template>
  <nav
    class="fixed inset-x-0 bottom-0 z-40 mx-auto w-full max-w-[520px] border-t border-line bg-surface lg:hidden"
    style="height: var(--bottom-bar-h)"
    aria-label="Navigasi utama"
  >
    <ul class="grid h-16 grid-cols-4">
      <li v-for="item in items" :key="item.to">
        <NuxtLink
          :to="item.to"
          class="tap flex h-full flex-col items-center justify-center gap-0.5"
          :aria-current="isActive(item.to) ? 'page' : undefined"
        >
          <span class="relative">
            <svg v-if="item.icon === 'home'" width="22" height="22" viewBox="0 0 24 24" :fill="isActive(item.to) ? '#3F6B4E' : 'none'" :stroke="isActive(item.to) ? '#3F6B4E' : '#736E64'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" /><polyline points="9 22 9 12 15 12 15 22" /></svg>
            <svg v-else-if="item.icon === 'kategori'" width="22" height="22" viewBox="0 0 24 24" :fill="isActive(item.to) ? '#3F6B4E' : 'none'" :stroke="isActive(item.to) ? '#3F6B4E' : '#736E64'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" /></svg>
            <svg v-else-if="item.icon === 'keranjang'" width="22" height="22" viewBox="0 0 24 24" :fill="isActive(item.to) ? '#3F6B4E' : 'none'" :stroke="isActive(item.to) ? '#3F6B4E' : '#736E64'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" /><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" /></svg>
            <svg v-else width="22" height="22" viewBox="0 0 24 24" :fill="isActive(item.to) ? '#3F6B4E' : 'none'" :stroke="isActive(item.to) ? '#3F6B4E' : '#736E64'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></svg>
            <span
              v-if="item.icon === 'keranjang' && cart.itemCount > 0"
              class="absolute -right-2 -top-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand-teal px-1 text-[9px] font-700 text-white"
              :class="{ bounce: cart.badgeBounce }"
            >{{ cart.itemCount > 99 ? '99+' : cart.itemCount }}</span>
          </span>
          <span class="text-[10px] leading-none" :class="isActive(item.to) ? 'font-600 text-brand-teal' : 'text-muted'">{{ item.label }}</span>
        </NuxtLink>
      </li>
    </ul>
  </nav>
</template>
