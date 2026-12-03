<script setup lang="ts">
import type { ProductCard as Product, Category } from '@cbm/shared';
import { SORT_OPTIONS } from '@cbm/shared';
import type { ProductFilters } from '~/components/FilterSheet.vue';

const route = useRoute();
const slug = computed(() => String(route.params.slug));

const filterOpen = ref(false);
const filters = reactive<ProductFilters>({
  size: '', color: '', price_min: '', price_max: '', in_stock: '', sort: 'terbaru',
});

// Halaman pertama diambil di setup agar ter-SSR (SEO listing — PRD §9.9).
// Hasilnya dibaca lewat computed, BUKAN efek samping: handler useAsyncData tidak
// dijalankan ulang saat hydration, sehingga mutasi ref di dalamnya membuat SSR
// dan client berbeda (hydration mismatch).
const { data: initial } = await useAsyncData(
  `category-${route.params.slug}`,
  async () => {
    try {
      const { data, meta } = await apiFetch<Product[]>(`/categories/${route.params.slug}/products`, {
        query: { page: 1, per_page: 20, sort: 'terbaru' },
      });
      return {
        items: data,
        lastPage: ((meta.last_page as number) ?? 1),
        category: (meta.category as Category | undefined) ?? null,
      };
    } catch {
      return { items: [] as Product[], lastPage: 1, category: null };
    }
  },
  { watch: [() => route.params.slug] },
);

/** Hasil fetch ulang (filter berubah / muat lebih banyak) menimpa payload awal. */
const override = ref<{ items: Product[]; lastPage: number; category: Category | null } | null>(null);

const products = computed(() => override.value?.items ?? initial.value?.items ?? []);
const lastPage = computed(() => override.value?.lastPage ?? initial.value?.lastPage ?? 1);
const category = computed(() => override.value?.category ?? initial.value?.category ?? null);

// Berpindah kategori (client-side): buang hasil fetch lama agar payload baru terbaca.
watch(slug, () => {
  override.value = null;
  page.value = 1;
});

const loading = ref(false);
const loadingMore = ref(false);
const page = ref(1);

useHead({
  title: computed(() => `${category.value?.name ?? 'Kategori'} — Cap Bunga Matahari`),
  meta: [
    { name: 'description', content: computed(() => `Belanja ${category.value?.name ?? 'bumbu dan rempah'} pilihan di Cap Bunga Matahari. Tanpa pengawet, dikemas segar.`) },
  ],
});

function filterQuery(): Record<string, string | number | undefined> {
  return {
    'filter[size]': filters.size || undefined,
    'filter[color]': filters.color || undefined,
    'filter[price_min]': filters.price_min || undefined,
    'filter[price_max]': filters.price_max || undefined,
    'filter[in_stock]': filters.in_stock || undefined,
    sort: filters.sort,
  };
}

/** Ambil satu halaman listing dan jadikan override aktif. */
async function fetchPage(p: number, reset: boolean) {
  const { data, meta } = await apiFetch<Product[]>(`/categories/${slug.value}/products`, {
    query: { ...filterQuery(), page: p, per_page: 20 },
  });
  override.value = {
    items: reset ? data : [...products.value, ...data],
    lastPage: (meta.last_page as number) ?? 1,
    category: (meta.category as Category | undefined) ?? category.value,
  };
  return data;
}

/** Refetch dari awal (dipakai saat filter berubah). */
async function load(reset = true) {
  if (reset) {
    loading.value = true;
    page.value = 1;
  } else {
    loadingMore.value = true;
  }
  try {
    const data = await fetchPage(page.value, reset);
    if (import.meta.client) track('view_item_list', { list_name: slug.value, count: data.length });
  } catch {
    if (reset) override.value = { items: [], lastPage: 1, category: category.value };
  } finally {
    loading.value = false;
    loadingMore.value = false;
  }
}

function applyFilters() {
  load();
}

function loadMore() {
  if (page.value >= lastPage.value) return;
  page.value += 1;
  load(false);
}

// Infinite scroll observer
const sentinel = ref<HTMLElement | null>(null);
onMounted(() => {
  const io = new IntersectionObserver(
    (entries) => {
      if (entries[0]?.isIntersecting && !loading.value && !loadingMore.value && page.value < lastPage.value) loadMore();
    },
    { rootMargin: '300px' },
  );
  if (sentinel.value) io.observe(sentinel.value);
  onBeforeUnmount(() => io.disconnect());
});

const activeFilterCount = computed(() =>
  Object.entries(filters).filter(([k, v]) => k !== 'sort' && v !== '').length,
);
const sortLabel = computed(() => SORT_OPTIONS.find((s) => s.key === filters.sort)?.label ?? 'Terbaru');
</script>

<template>
  <div class="pb-24">
    <AppHeader :back="true" :title="category?.name ?? 'Kategori'" />

    <nav class="px-3 pt-2 text-[11px] text-muted" aria-label="Breadcrumb">
      <NuxtLink to="/">Home</NuxtLink> › <span>{{ category?.name ?? slug }}</span>
    </nav>

    <div class="sticky top-14 z-30 mt-2 flex items-center justify-between border-b border-line bg-bg px-3 py-2">
      <button class="tap flex items-center gap-2 rounded-full bg-surface px-4 py-2 text-[13px] font-600 text-ink shadow-card" @click="filterOpen = true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2A2925" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M7 12h10M10 18h4" /></svg>
        Filter &amp; Urutkan
        <span v-if="activeFilterCount" class="flex h-5 w-5 items-center justify-center rounded-full bg-brand-teal text-[10px] text-white">{{ activeFilterCount }}</span>
      </button>
      <span class="text-[12px] text-muted">{{ sortLabel }}</span>
    </div>

    <div v-if="loading" class="mt-3">
      <SkeletonProduct :count="8" />
    </div>

    <template v-else>
      <div v-if="products.length" class="mt-3">
        <ProductGrid :products="products" :cols="4" />
        <div ref="sentinel" class="h-1" />
        <div v-if="loadingMore" class="py-4"><SkeletonProduct :count="2" /></div>
        <div v-else-if="page < lastPage" class="flex justify-center py-5">
          <button class="tap rounded-full border border-brand-teal px-6 py-2.5 text-[14px] font-700 text-brand-teal" @click="loadMore">Muat lebih banyak</button>
        </div>
      </div>
      <EmptyState
        v-else
        icon="search"
        title="Tidak ada produk"
        description="Coba ubah filter atau lihat kategori lain."
        action-label="Lihat kategori lain"
        action-to="/"
      />
    </template>

    <FilterSheet v-model="filterOpen" :model="filters" @apply="applyFilters" />
  </div>
</template>
