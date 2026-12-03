<script setup lang="ts">
const props = withDefaults(
  defineProps<{
    title?: string;
    back?: boolean;
    subtitle?: string;
    /** Pencarian produk selalu tersedia; nonaktifkan di halaman yang sudah
     *  punya field pencarian sendiri (mis. FAQ). */
    search?: boolean;
  }>(),
  { title: 'Cap Bunga Matahari', back: false, subtitle: '', search: true },
);

const router = useRouter();

// Halaman berjudul (back) menaruh judul di baris utama + pencarian di baris
// kedua; halaman tanpa judul (beranda) menaruh pencarian di baris utama —
// tetap muat di samping logo pada layar 360px. Keranjang tidak lagi ada di
// header: ikon + badge sudah ada di bottom nav.
const showTitle = computed(() => Boolean(props.back && props.title));
const searchInMainRow = computed(() => props.search && !showTitle.value);

function goBack() {
  if (window.history.length > 1) router.back();
  else router.push('/');
}
</script>

<template>
  <header class="sticky top-0 z-40 bg-brand-yellow pt-safe lg:hidden">
    <div class="flex h-14 items-center gap-2 px-3">
      <button
        v-if="back"
        class="tap -ml-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-full active:bg-brand-yellow-deep focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:outline-none"
        aria-label="Kembali"
        @click="goBack"
      >
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2A2925" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6" /></svg>
      </button>

      <NuxtLink v-else to="/" class="tap flex shrink-0 items-center gap-2" aria-label="Cap Bunga Matahari beranda">
        <BrandLogo :size="42" />
      </NuxtLink>

      <!-- Beranda: pencarian mengisi ruang antara logo dan keranjang -->
      <div v-if="searchInMainRow" class="min-w-0 flex-1">
        <NuxtLink to="/cari" class="block" aria-label="Cari produk">
          <SearchBar :model-value="''" disabled placeholder="Cari produk..." />
        </NuxtLink>
      </div>

      <div v-else class="min-w-0 flex-1">
        <template v-if="showTitle">
          <h1 class="heading-font truncate text-[18px] font-700 leading-tight text-ink">{{ props.title }}</h1>
          <p v-if="props.subtitle" class="truncate text-[11px] text-ink/70">{{ props.subtitle }}</p>
        </template>
      </div>
    </div>

    <!-- Halaman berjudul: pencarian di baris kedua agar judul tetap tampil -->
    <div v-if="search && showTitle" class="px-3 pb-2">
      <NuxtLink to="/cari" class="block" aria-label="Cari produk">
        <SearchBar :model-value="''" disabled placeholder="Cari produk..." />
      </NuxtLink>
    </div>

    <slot />
  </header>
</template>
