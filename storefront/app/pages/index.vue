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
    const { data, meta } = await apiFetch<Product[]>(`/products?per_page=${ALL_PER_PAGE}`);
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
      `/products?per_page=${ALL_PER_PAGE}&page=${next}`,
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
const categoryLink = (slug: string) => `/kategori/${slug}`;
</script>

<template>
  <div class="pb-24 lg:pb-10">
    <!-- Heading utama halaman: teks banner kini menempel di dalam gambar,
         jadi H1 dipertahankan tersembunyi agar struktur heading & SEO tetap utuh. -->
    <h1 class="sr-only">Cap Bunga Matahari — Saus, Minyak &amp; Bumbu Instant untuk Dapur</h1>

    <AppHeader />

    <div v-if="loading" class="mt-3 space-y-4">
      <div class="shimmer mx-3 h-40 rounded-lg lg:mx-0 lg:h-[480px] lg:rounded-3xl" />
      <SkeletonProduct :count="4" />
    </div>

    <template v-else-if="home">
      <!-- Hero: carousel mobile, dua kolom desktop -->
      <HeroCarousel class="mt-3" :banners="home.banners" />
      <DesktopHero class="mt-6" :banners="home.banners" />

      <!-- Kategori -->
      <section class="mt-5 lg:mt-12">
        <div class="mb-3 flex items-center justify-between px-3 lg:mb-6 lg:px-0">
          <h2 class="heading-font text-[16px] font-700 text-ink lg:text-2xl">Kategori</h2>
          <NuxtLink to="/kategori" class="flex items-center gap-1 text-[13px] font-600 text-brand-teal focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none rounded lg:text-[15px]">
            Lihat semua
            <svg class="hidden lg:inline" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </NuxtLink>
        </div>
        <CategoryCircles :categories="categories" />
      </section>

      <!-- Flash sale: hanya tampil bila ada campaign berjalan -->
      <FlashSaleSection
        v-if="flash && flash.items.length"
        class="mt-5 lg:mt-12"
        :campaign="flash.campaign"
        :items="flash.items"
      />

      <!-- Produk Terpopuler -->
      <section class="mt-5 lg:mt-12">
        <div class="mb-3 flex items-center justify-between px-3 lg:mb-6 lg:px-0">
          <h2 class="heading-font text-[16px] font-700 text-ink lg:text-2xl">Produk Terpopuler</h2>
          <NuxtLink to="/cari?sort=terpopuler" class="flex items-center gap-1 text-[13px] font-600 text-brand-teal focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none rounded lg:text-[15px]">
            Lihat semua
            <svg class="hidden lg:inline" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </NuxtLink>
        </div>
        <!-- Mobile: scroll horizontal -->
        <div class="no-scrollbar flex gap-3 overflow-x-auto px-3 pb-1 lg:hidden">
          <div v-for="(p, i) in home.popular_products.slice(0, 8)" :key="p.id" class="w-[45%] max-w-[170px] shrink-0">
            <ProductCard :product="p" :index="i" />
          </div>
        </div>
        <!-- Desktop: grid 4 kolom (8 produk = 2 baris penuh) -->
        <div class="hidden gap-6 lg:grid lg:grid-cols-4">
          <ProductCard v-for="(p, i) in home.popular_products.slice(0, 8)" :key="p.id" :product="p" :index="i" />
        </div>
      </section>

      <!-- Semua Produk: infinite scroll — muat terus saat di-scroll sampai
           habis, baru section berikutnya & footer terjangkau. -->
      <section class="mt-6 lg:mt-12">
        <div class="mb-3 flex items-center justify-between px-3 lg:mb-6 lg:px-0">
          <h2 class="heading-font text-[16px] font-700 text-ink lg:text-2xl">Semua Produk</h2>
          <NuxtLink to="/cari" class="flex items-center gap-1 text-[13px] font-600 text-brand-teal focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none rounded lg:text-[15px]">
            Lihat semua
            <svg class="hidden lg:inline" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </NuxtLink>
        </div>
        <ProductGrid :products="allProducts" :cols="2" />
        <!-- Sentinel: mendekat = muat halaman berikutnya. -->
        <div ref="sentinel" aria-hidden="true" class="h-px" />
        <p v-if="loadingMore" class="py-4 text-center text-[13px] text-muted">Memuat produk…</p>
      </section>

      <!-- Belanja per kategori -->
      <section class="mt-6 lg:mt-12">
        <h2 class="heading-font mb-3 px-3 text-[16px] font-700 text-ink lg:mb-6 lg:px-0 lg:text-2xl">Belanja per Kategori</h2>
        <div class="no-scrollbar flex gap-2 overflow-x-auto px-3 lg:flex-wrap lg:px-0">
          <NuxtLink
            v-for="a in categories"
            :key="a.slug"
            :to="categoryLink(a.slug)"
            class="tap shrink-0 rounded-full border border-line bg-surface px-4 py-2 text-[13px] font-600 text-ink shadow-card focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none lg:px-5 lg:text-[14px] lg:transition lg:duration-200 lg:hover:border-brand-teal lg:hover:text-brand-teal"
          >{{ a.name }}</NuxtLink>
        </div>
      </section>

      <!-- Promo: kartu tunggal mobile, dua kolom desktop -->
      <section class="mt-6 px-3 lg:hidden">
        <NuxtLink to="/cari?sort=diskon" class="relative block overflow-hidden rounded-lg">
          <div class="flex items-center justify-between bg-pastel-peach px-5 py-5">
            <div>
              <p class="heading-font text-[17px] font-700 text-ink">Promo Spesial</p>
              <p class="text-[13px] text-ink/70">Diskon hingga 30% untuk minyak dan saus terpilih</p>
            </div>
            <span class="rounded-full bg-brand-teal px-4 py-2 text-[13px] font-700 text-white">Belanja</span>
          </div>
        </NuxtLink>
      </section>
      <section class="mt-12 hidden grid-cols-2 gap-6 lg:grid">
        <PromoBanner
          tone="mint"
          title="Bumbu Instant Baru"
          description="Praktis tinggal masak — rasa rumahan tanpa menumis bumbu dari nol."
          cta-label="Belanja Bumbu"
          to="/kategori/bumbu-masak-instant"
        />
        <PromoBanner
          tone="peach"
          title="Promo Spesial"
          description="Diskon hingga 30% untuk minyak goreng dan saus pilihan."
          cta-label="Lihat Promo"
          to="/cari?sort=diskon"
        />
      </section>

      <!-- Keunggulan: 3 kolom mobile, 4 kolom desktop -->
      <TrustBlock class="mt-6 lg:hidden" />
      <TrustBar class="mt-12" />

      <!-- Testimoni (desktop) -->
      <section class="mt-16 hidden lg:block" aria-label="Testimoni pelanggan">
        <h2 class="heading-font text-2xl font-700 text-ink">Kata Para Ibu</h2>
        <p class="mt-1 text-[14px] text-muted-strong">Cerita dari pelanggan yang memasak bersama Cap Bunga Matahari.</p>
        <div class="mt-6 grid grid-cols-3 gap-6">
          <TestimonialCard
            v-for="t in TESTIMONIALS"
            :key="t.name"
            :name="t.name"
            :quote="t.quote"
            :rating="t.rating"
          />
        </div>
      </section>

      <AppFooter class="mt-6 lg:hidden" />
    </template>

    <div v-else class="px-4 py-10 text-center text-[14px] text-muted">
      Gagal memuat data. Periksa koneksi backend API.
    </div>

    <span class="hidden">{{ config.public.apiBase }}</span>
  </div>
</template>
