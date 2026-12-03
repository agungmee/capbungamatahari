<script setup lang="ts">
import type { ProductCard as Product } from '@cbm/shared';

useHead({
  title: 'Cari Produk — Cap Bunga Matahari',
  meta: [{ name: 'description', content: 'Cari saus, minyak, cuka, atau bumbu instant di Cap Bunga Matahari.' }],
});

const HISTORY_KEY = 'cbm_search_history';
const query = ref('');
const results = ref<Product[]>([]);
const loading = ref(false);
const searched = ref(false);
const history = ref<string[]>([]);

const SUGGESTIONS = ['Saus', 'Sambal', 'Minyak', 'Cuka', 'Bumbu Instant', 'Mayones', 'Kecap'];

onMounted(() => {
  const raw = localStorage.getItem(HISTORY_KEY);
  history.value = raw ? (JSON.parse(raw) as string[]) : [];
  const q = route.query.q;
  if (typeof q === 'string' && q) { query.value = q; runSearch(q); }
});

const route = useRoute();

let timer: ReturnType<typeof setTimeout> | null = null;
watch(query, (v) => {
  if (timer) clearTimeout(timer);
  if (!v.trim()) { results.value = []; searched.value = false; return; }
  timer = setTimeout(() => runSearch(v), 300); // debounce 300ms (PRD §8.5)
});

async function runSearch(q: string) {
  const term = q.trim();
  if (!term) return;
  loading.value = true;
  searched.value = true;
  pushHistory(term);
  track('search', { search_term: term });
  try {
    const { data } = await apiFetch<Product[]>('/search', { query: { q: term } });
    results.value = data;
  } catch { results.value = []; } finally { loading.value = false; }
}

function pushHistory(term: string) {
  history.value = [term, ...history.value.filter((h) => h !== term)].slice(0, 8);
  localStorage.setItem(HISTORY_KEY, JSON.stringify(history.value));
}
function clearHistory() {
  history.value = [];
  localStorage.removeItem(HISTORY_KEY);
}
function useSuggestion(s: string) {
  query.value = s;
}

const emptyDesc = computed(() => `Tidak ada hasil untuk \u201C${query.value}\u201D. Coba kata kunci lain.`);
</script>

<template>
  <div class="pb-24">
    <header class="sticky top-0 z-40 bg-brand-yellow pt-safe">
      <div class="flex h-14 items-center gap-2 px-3">
        <NuxtLink to="/" class="tap flex h-10 w-10 items-center justify-center rounded-full" aria-label="Kembali">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E2A2B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6" /></svg>
        </NuxtLink>
        <div class="flex-1">
          <SearchBar v-model="query" autofocus />
        </div>
      </div>
    </header>

    <div v-if="!searched" class="p-3">
      <div v-if="history.length" class="mb-5">
        <div class="mb-2 flex items-center justify-between">
          <h2 class="text-[13px] font-600 text-ink">Riwayat pencarian</h2>
          <button class="text-[12px] text-brand-teal" @click="clearHistory">Hapus</button>
        </div>
        <div class="flex flex-wrap gap-2">
          <button v-for="h in history" :key="h" class="tap rounded-full bg-surface px-3 py-1.5 text-[13px] text-ink shadow-card" @click="useSuggestion(h)">{{ h }}</button>
        </div>
      </div>
      <div>
        <h2 class="mb-2 text-[13px] font-600 text-ink">Saran pencarian</h2>
        <div class="flex flex-wrap gap-2">
          <button v-for="s in SUGGESTIONS" :key="s" class="tap rounded-full border border-line bg-surface px-3 py-1.5 text-[13px] text-ink" @click="useSuggestion(s)">{{ s }}</button>
        </div>
      </div>
    </div>

    <div v-else-if="loading" class="mt-3"><SkeletonProduct :count="6" /></div>

    <template v-else>
      <p v-if="results.length" class="px-3 pt-3 text-[12px] text-muted">{{ results.length }} hasil untuk "{{ query }}"</p>
      <ProductGrid v-if="results.length" :products="results" :cols="4" class="mt-3" />
      <EmptyState
        v-else
        icon="search"
        title="Tidak ditemukan"
        :description="emptyDesc"
        action-label="Kembali ke beranda"
        action-to="/"
      />
    </template>
  </div>
</template>
