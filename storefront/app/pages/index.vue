<script setup lang="ts">
import type { FlashSaleResponse, HomeResponse, ProductCard as Product } from '@cbm/shared';
import { TESTIMONIALS } from '~/config/site';

useHead({
  title: 'Cap Bunga Matahari — Saus, Minyak & Bumbu Instant untuk Dapur',
  meta: [
    { name: 'description', content: 'Cap Bunga Matahari jual saus & dressing, minyak, cuka, dan bumbu masak instant. Kemasan tersegel berlabel, kirim ke seluruh Indonesia. Belanja cepat dari HP.' },
    { property: 'og:title', content: 'Cap Bunga Matahari — Saus, Minyak & Bumbu Instant' },
    { property: 'og:description', content: 'Saus, minyak, cuka, dan bumbu instant untuk dapur sehari-hari. Belanja cepat dan nyaman.' },
    { property: 'og:type', content: 'website' },
  ],
});

const config = useRuntimeConfig();

// Ambil di setup agar ter-SSR (LCP & SEO — PRD §9.9).
const { data: loaded } = await useAsyncData('home', async () => {
  try {
    const { data } = await apiFetch<HomeResponse>('/home');
    return data;
  } catch {
    return { banners: [], categories: [], popular_products: [], new_products: [] } as HomeResponse;
  }
});

const home = computed(() => loaded.value);

// Flash sale: null bila tak ada campaign berjalan (section disembunyikan).
const { data: flash } = await useAsyncData('flash-sale', async () => {
  try {
    const { data } = await apiFetch<FlashSaleResponse | null>('/flash-sale');
    return data ?? null;
  } catch {
    return null;
  }
});
const loading = computed(() => !home.value);

/* ---------- Semua Produk: infinite scroll ---------- */
const ALL_PER_PAGE = 24;

const { data: allFirst } = await useAsyncData('all-products', async () => {
  try {
    const { data, meta } = await apiFetch<Product[]>(`/products?sort=beranda&per_page=${ALL_PER_PAGE}`);
    return {
      items: data,
      lastPage: Number(meta?.last_page ?? 1),
      total: Number(meta?.total ?? data.length),
    };
  } catch {
    return { items: [] as Product[], lastPage: 1, total: 0 };
  }
});

const allProducts = ref<Product[]>([...(allFirst.value?.items ?? [])]);
const allLastPage = ref(allFirst.value?.lastPage ?? 1);
const allPage = ref(1);
const loadingMore = ref(false);
const sentinel = ref<HTMLElement | null>(null);
let observer: IntersectionObserver | null = null;

const hasMore = computed(() => allPage.value < allLastPage.value);

async function loadMoreProducts(): Promise<void> {
  if (loadingMore.value || !hasMore.value) return;
  loadingMore.value = true;
  const next = allPage.value + 1;
  try {
    const { data, meta } = await apiFetch<Product[]>(
      `/products?sort=beranda&per_page=${ALL_PER_PAGE}&page=${next}`,
    );
    // Cegah duplikat bila respons ulang (mis. saat cache berubah di tengah jalan).
    const known = new Set(allProducts.value.map((p) => p.id));
    allProducts.value.push(...data.filter((p) => !known.has(p.id)));
    allPage.value = next;
    allLastPage.value = Number(meta?.last_page ?? next);
  } catch {
    // Biarkan hasMore tetap true — percobaan berikutnya saat sentinel tersentuh lagi.
  } finally {
    loadingMore.value = false;
  }
}

onMounted(() => {
  if (home.value) {
    track('view_item_list', { list_name: 'home_popular', count: home.value.popular_products.length });
  }

  // Sentinel di bawah grid: saat mendekat, muat halaman berikutnya sampai habis.
  observer = new IntersectionObserver(
    (entries) => {
      if (entries.some((e) => e.isIntersecting)) void loadMoreProducts();
    },
    { rootMargin: '600px 0px' },
  );
  if (sentinel.value) observer.observe(sentinel.value);
});

onBeforeUnmount(() => {
  observer?.disconnect();
  observer = null;
});

const categories = computed(() => home.value?.categories ?? []);

// Kartu promo: tampil di samping banner (desktop) & berdampingan (mobile).
const PROMOS = [
  {
    eyebrow: 'Baru',
    title: 'Bumbu Instant Baru',
    description: 'Praktis tinggal masak — rasa rumahan tanpa menumis bumbu dari nol.',
    ctaLabel: 'Belanja Bumbu',
    to: '/kategori/bumbu-masak-instant',
    tone: 'mint' as const,
    icon: 'leaf' as const,
  },
  {
    eyebrow: 'Promo',
    title: 'Promo Spesial',
    description: 'Diskon hingga 30% untuk minyak goreng dan saus pilihan.',
    ctaLabel: 'Lihat Promo',
    to: '/cari?sort=diskon',
    tone: 'peach' as const,
    icon: 'tag' as const,
  },
];
</script>

<template>
  <div class="pb-24 lg:pb-12">
    <!-- Heading utama halaman: teks banner menempel di dalam gambar, jadi H1
         dipertahankan tersembunyi agar struktur heading & SEO tetap utuh. -->
    <h1 class="sr-only">Cap Bunga Matahari — Saus, Minyak &amp; Bumbu Instant untuk Dapur</h1>

    <AppHeader />

    <div v-if="loading" class="mt-3 space-y-4 lg:mt-6">
      <div class="shimmer mx-3 aspect-[2/1] rounded-2xl lg:mx-0 lg:aspect-auto lg:h-[390px] lg:rounded-3xl" />
      <SkeletonProduct :count="4" />
    </div>

    <template v-else-if="home">
      <!-- Hero: banner pendek (2:1) + dua kartu promo di sisi kanan (desktop) -->
      <HeroCarousel class="mt-3" :banners="home.banners" />
      <section class="mt-6 hidden grid-cols-12 gap-5 lg:grid">
        <DesktopHero class="col-span-8" :banners="home.banners" />
        <div class="col-span-4 grid grid-rows-2 gap-5">
          <PromoTile v-for="p in PROMOS" :key="p.title" v-bind="p" />
        </div>
      </section>

      <!-- Kategori -->
      <section class="mt-6 lg:mt-14">
        <div class="mb-3 flex items-end justify-between px-3 lg:mb-5 lg:px-0">
          <div>
            <h2 class="heading-font text-[17px] font-600 tracking-tight text-ink lg:text-[26px]">Belanja per Kategori</h2>
            <p class="mt-0.5 hidden text-[14px] text-muted-strong lg:block">Saus, minyak, cuka, dan bumbu instant untuk dapur harian.</p>
          </div>
          <NuxtLink to="/kategori" class="see-all">
            Lihat semua
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </NuxtLink>
        </div>
        <CategoryCircles :categories="categories" />
      </section>

      <!-- Flash sale: hanya tampil bila ada campaign berjalan -->
      <FlashSaleSection
        v-if="flash && flash.items.length"
        class="mt-6 lg:mt-14"
        :campaign="flash.campaign"
        :items="flash.items"
      />

      <!-- Produk Terpopuler — kartu berukuran sama dengan grid Semua Produk -->
      <section class="mt-7 lg:mt-14">
        <div class="mb-3 flex items-end justify-between px-3 lg:mb-5 lg:px-0">
          <div>
            <h2 class="heading-font text-[17px] font-600 tracking-tight text-ink lg:text-[26px]">Produk Terpopuler</h2>
            <p class="mt-0.5 hidden text-[14px] text-muted-strong lg:block">Pilihan favorit pelanggan Cap Bunga Matahari.</p>
          </div>
          <NuxtLink to="/cari?sort=terpopuler" class="see-all">
            Lihat semua
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </NuxtLink>
        </div>
        <!-- Mobile: scroll horizontal, lebar kartu = lebar kolom grid 2 kolom -->
        <div class="no-scrollbar flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-3 px-3 pb-1 lg:hidden">
          <div v-for="(p, i) in home.popular_products.slice(0, 8)" :key="p.id" class="w-[calc(50%-6px)] shrink-0 snap-start">
            <ProductCard :product="p" :index="i" />
          </div>
        </div>
        <!-- Desktop: satu baris penuh, kolom sama dengan ProductGrid (4 di lg, 5 di xl) -->
        <div class="hidden gap-5 lg:grid lg:grid-cols-4 xl:grid-cols-5">
          <ProductCard
            v-for="(p, i) in home.popular_products.slice(0, 5)"
            :key="p.id"
            :product="p"
            :index="i"
            :class="i === 4 ? 'xl:flex lg:max-xl:hidden' : ''"
          />
        </div>
      </section>

      <!-- Promo (mobile): dua kartu berdampingan -->
      <section class="mt-7 grid grid-cols-2 gap-3 px-3 lg:hidden">
        <PromoTile v-for="p in PROMOS" :key="p.title" v-bind="p" />
      </section>

      <!-- Semua Produk: infinite scroll — muat terus saat di-scroll sampai
           habis, baru section berikutnya & footer terjangkau. -->
      <section class="mt-7 lg:mt-14">
        <div class="mb-3 flex items-end justify-between px-3 lg:mb-5 lg:px-0">
          <div>
            <h2 class="heading-font text-[17px] font-600 tracking-tight text-ink lg:text-[26px]">Semua Produk</h2>
            <p class="mt-0.5 hidden text-[14px] text-muted-strong lg:block">Kemasan eceran hingga paket grosir per karton.</p>
          </div>
          <NuxtLink to="/cari" class="see-all">
            Lihat semua
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </NuxtLink>
        </div>
        <ProductGrid :products="allProducts" :cols="2" />
        <!-- Sentinel: mendekat = muat halaman berikutnya. -->
        <div ref="sentinel" aria-hidden="true" class="h-px" />
        <p v-if="loadingMore" class="py-4 text-center text-[13px] text-muted">Memuat produk…</p>
      </section>

      <!-- Keunggulan: 2 kartu mobile, 3 kolom desktop -->
      <TrustBlock class="mt-8 lg:hidden" />
      <TrustBar class="mt-14" />

      <!-- Testimoni (desktop) -->
      <section class="mt-16 hidden lg:block" aria-label="Testimoni pelanggan">
        <h2 class="heading-font text-[26px] font-600 tracking-tight text-ink">Kata Para Ibu</h2>
        <p class="mt-0.5 text-[14px] text-muted-strong">Cerita dari pelanggan yang memasak bersama Cap Bunga Matahari.</p>
        <div class="mt-5 grid grid-cols-3 gap-5">
          <TestimonialCard
            v-for="t in TESTIMONIALS"
            :key="t.name"
            :name="t.name"
            :quote="t.quote"
            :rating="t.rating"
          />
        </div>
      </section>

      <AppFooter class="mt-8 lg:hidden" />
    </template>

    <div v-else class="px-4 py-10 text-center text-[14px] text-muted">
      Gagal memuat data. Periksa koneksi backend API.
    </div>

    <span class="hidden">{{ config.public.apiBase }}</span>
  </div>
</template>

<style scoped>
.see-all {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  flex-shrink: 0;
  border-radius: 9999px;
  padding: 6px 12px;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--color-brand-teal-dark);
  background: var(--color-pastel-mint);
  transition: background-color 200ms ease, color 200ms ease;
}
.see-all:hover { background: var(--color-brand-teal); color: #fff; }
.see-all:focus-visible { outline: none; box-shadow: 0 0 0 2px var(--color-brand-teal); }
@media (min-width: 1024px) {
  .see-all { font-size: 14px; padding: 8px 16px; }
}
</style>
