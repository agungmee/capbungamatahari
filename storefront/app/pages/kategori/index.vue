<script setup lang="ts">
import type { Category } from '@cbm/shared';

useHead({
  title: 'Kategori — Cap Bunga Matahari',
  meta: [{ name: 'description', content: 'Jelajahi kategori Cap Bunga Matahari: saus & dressing, minyak, cuka, dan bumbu masak instant.' }],
});

const categories = ref<Category[]>([]);
const loading = ref(true);

onMounted(async () => {
  try {
    const { data } = await apiFetch<Category[]>('/categories');
    categories.value = data;
  } catch { categories.value = []; } finally { loading.value = false; }
});
</script>

<template>
  <div class="pb-24">
    <AppHeader title="Kategori" :back="true" />

    <div v-if="loading" class="grid grid-cols-2 gap-3 p-3 sm:grid-cols-3">
      <div v-for="i in 6" :key="i" class="shimmer h-24 rounded-md" />
    </div>

    <div v-else class="grid grid-cols-2 gap-3 p-3 sm:grid-cols-3">
      <NuxtLink
        v-for="c in categories"
        :key="c.id"
        :to="`/kategori/${c.slug}`"
        class="tap hover-lift flex flex-col items-center gap-2 rounded-2xl border border-line/80 bg-surface p-4 shadow-card"
      >
        <span class="flex h-16 w-16 items-center justify-center rounded-2xl text-ink" :style="{ backgroundColor: (c.color && /^#[0-9a-f]{6}$/i.test(c.color) ? c.color : '#E5EEDF') + '33' }">
          <CategoryIcon :name="c.icon" :size="30" />
        </span>
        <span class="text-center text-[13px] font-600 text-ink">{{ c.name }}</span>
        <span class="text-[11px] text-muted">{{ c.product_count }} produk</span>
      </NuxtLink>
    </div>

    <EmptyState
      v-if="!loading && !categories.length"
      icon="box"
      title="Belum ada kategori"
      description="Kategori akan segera hadir."
      action-label="Ke beranda"
      action-to="/"
    />
  </div>
</template>
