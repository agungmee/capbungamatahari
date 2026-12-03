<script setup lang="ts">
/**
 * Header desktop (lg ke atas) — PRD §7.1/§7.3 disesuaikan layar lebar:
 * bar pengumuman, nav utama dengan dropdown kategori, pencarian lebar,
 * ikon akun/wishlist/keranjang. Sticky dengan bayangan setelah scroll.
 * Mobile tetap memakai AppHeader (lihat lg:hidden di sana).
 */
import type { Category } from '@cbm/shared';
import { useCartStore } from '~/stores/cart';
import { ANNOUNCEMENT_BAR, MAIN_NAV } from '~/config/site';

const props = withDefaults(
  defineProps<{ title?: string; back?: boolean }>(),
  { title: 'Cap Bunga Matahari', back: false },
);

const router = useRouter();
const cart = useCartStore();

const scrolled = ref(false);
const catOpen = ref(false);
const query = ref('');

// Dropdown kategori diambil dari API (pohon aktif, tanpa product_count).
const { data: catTree } = useAsyncData(
  'nav-categories',
  async () => {
    try {
      const { data } = await apiFetch<Category[]>('/categories');
      return data;
    } catch {
      return [] as Category[];
    }
  },
  { getCachedData: (key, nuxtApp) => nuxtApp.payload.data[key] as Category[] | undefined },
);

onMounted(() => {
  const onScroll = () => { scrolled.value = window.scrollY > 4; };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
  onBeforeUnmount(() => window.removeEventListener('scroll', onScroll));
});

function goBack() {
  if (window.history.length > 1) router.back();
  else router.push('/');
}

function onSearch() {
  const q = query.value.trim();
  navigateTo(q ? `/cari?q=${encodeURIComponent(q)}` : '/cari');
}
</script>

<template>
  <!--
    Dua root terpisah, bukan satu wrapper. Bila announcement bar & header
    dibungkus div yang tingginya hanya ~108px, sticky header cuma bertahan
    108px lalu ikut terbawa keluar viewport — induk sticky harus setinggi
    seluruh halaman (root layout).
  -->
  <!-- Bar pengumuman: menggulir natural keluar viewport saat scroll -->
  <div class="hidden bg-brand-teal-dark text-white lg:block">
    <div class="mx-auto flex h-9 max-w-7xl items-center justify-center px-8">
      <p class="text-[12px] font-500 tracking-wide">{{ ANNOUNCEMENT_BAR }}</p>
    </div>
  </div>

  <!-- Header: menempel di atas sepanjang halaman -->
  <header
    class="sticky top-0 z-50 hidden bg-brand-yellow shadow-none transition-shadow duration-200 lg:block"
    :class="scrolled ? 'shadow-md' : ''"
  >
    <div class="mx-auto flex h-[72px] max-w-7xl items-center gap-8 px-8">
        <!-- Logo -->
        <button
          v-if="props.back"
          class="tap flex h-11 w-11 shrink-0 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
          aria-label="Kembali"
          @click="goBack"
        >
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E2A2B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6" /></svg>
        </button>
        <NuxtLink to="/" class="flex shrink-0 items-center gap-2.5 focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none rounded">
          <BrandLogo :size="60" decorative />
        </NuxtLink>

        <h1 v-if="props.back && props.title" class="heading-font min-w-0 flex-1 truncate text-[20px] font-700 text-ink">
          {{ props.title }}
        </h1>

        <!-- Navigasi utama -->
        <nav v-else class="flex flex-1 items-center gap-1" aria-label="Menu utama desktop">
          <NuxtLink
            v-for="item in MAIN_NAV.slice(0, 1)"
            :key="item.to"
            :to="item.to"
            class="tap whitespace-nowrap rounded px-3 py-2 text-[14px] font-600 text-ink transition-colors hover:bg-brand-yellow-deep focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
            :aria-current="$route.path === item.to ? 'page' : undefined"
          >{{ item.label }}</NuxtLink>

          <!-- Dropdown kategori -->
          <div
            class="relative"
            @mouseenter="catOpen = true"
            @mouseleave="catOpen = false"
            @focusin="catOpen = true"
            @focusout="catOpen = false"
            @keydown.esc="catOpen = false"
          >
            <button
              class="tap flex items-center gap-1 whitespace-nowrap rounded px-3 py-2 text-[14px] font-600 text-ink transition-colors hover:bg-brand-yellow-deep focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
              :aria-expanded="catOpen"
              aria-haspopup="true"
            >
              Kategori
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="transition-transform duration-200" :class="catOpen ? 'rotate-180' : ''"><path d="M6 9l6 6 6-6" /></svg>
            </button>
            <Transition name="fade">
              <div
                v-if="catOpen"
                class="absolute left-0 top-full z-50 w-64 rounded-md border border-black/5 bg-surface p-2 shadow-card-hover"
                role="menu"
              >
                <NuxtLink
                  v-for="c in catTree"
                  :key="c.id"
                  :to="`/kategori/${c.slug}`"
                  class="block rounded px-3 py-2 text-[13px] font-600 text-ink hover:bg-bg focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
                  role="menuitem"
                  @click="catOpen = false"
                >
                  {{ c.name }}
                  <span v-if="c.children?.length" class="mt-1 block pl-3 text-[12px] font-400 text-muted">
                    {{ c.children.map((k) => k.name).join(' · ') }}
                  </span>
                </NuxtLink>
              </div>
            </Transition>
          </div>

          <NuxtLink
            v-for="item in MAIN_NAV.slice(1)"
            :key="item.to"
            :to="item.to"
            class="tap whitespace-nowrap rounded px-3 py-2 text-[14px] font-600 text-ink transition-colors hover:bg-brand-yellow-deep focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
            :class="item.minBreakpoint === 'xl' ? 'hidden xl:block' : ''"
            :aria-current="$route.path === item.to ? 'page' : undefined"
          >{{ item.label }}</NuxtLink>
        </nav>

        <!-- Aksi kanan -->
        <div class="flex shrink-0 items-center gap-2">
          <form class="relative" role="search" @submit.prevent="onSearch">
            <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6B7B7C" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M21 21l-4.3-4.3" /></svg>
            <input
              v-model="query"
              type="search"
              placeholder="Cari bumbu, sambal, atau rempah..."
              aria-label="Cari produk"
              class="h-10 w-64 rounded-full border border-black/10 bg-white/90 pr-4 pl-9 text-[13px] text-ink placeholder:text-muted focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none 2xl:w-80"
            />
          </form>

          <NuxtLink
            to="/akun"
            class="flex h-11 w-11 items-center justify-center rounded-full transition-colors hover:bg-brand-yellow-deep focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
            aria-label="Akun saya"
          >
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="#1E2A2B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></svg>
          </NuxtLink>
          <NuxtLink
            to="/wishlist"
            class="flex h-11 w-11 items-center justify-center rounded-full transition-colors hover:bg-brand-yellow-deep focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
            aria-label="Wishlist"
          >
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="#1E2A2B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
          </NuxtLink>
          <NuxtLink
            to="/keranjang"
            class="relative flex h-11 w-11 items-center justify-center rounded-full transition-colors hover:bg-brand-yellow-deep focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
            aria-label="Keranjang"
          >
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="#1E2A2B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" /><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" /></svg>
            <span
              v-if="cart.itemCount > 0"
              class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-teal px-1 text-[10px] font-700 text-white"
              :class="{ bounce: cart.badgeBounce }"
            >{{ cart.itemCount > 99 ? '99+' : cart.itemCount }}</span>
          </NuxtLink>
        </div>
      </div>
  </header>
</template>
