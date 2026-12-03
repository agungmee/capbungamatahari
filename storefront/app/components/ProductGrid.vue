<script setup lang="ts">
import type { ProductCard as Product } from '@cbm/shared';

/**
 * Grid produk responsif: 2 kolom mobile (tak berubah), 3 di md, 4 di lg, 5 di xl.
 * Jarak antar kartu melebar di lg (gap-5) sesuai tata letak desktop.
 */
withDefaults(defineProps<{ products: Product[]; cols?: number }>(), { cols: 2 });
</script>

<template>
  <div
    class="grid gap-3 px-3 lg:gap-5 lg:px-0"
    :class="cols === 2
      ? 'grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5'
      : 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5'"
  >
    <ProductCard v-for="(p, i) in products" :key="p.id" :product="p" :index="i" />
  </div>
</template>
