<script setup lang="ts">
withDefaults(defineProps<{ count?: number; cols?: number }>(), { count: 6, cols: 2 });
</script>

<template>
  <div class="grid gap-3 px-3" :class="cols === 2 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4'">
    <div v-for="i in count" :key="i" class="overflow-hidden rounded-md bg-surface shadow-card">
      <div class="shimmer w-full" style="aspect-ratio: 1 / 1" />
      <div class="space-y-2 p-2.5">
        <div class="shimmer h-3 w-3/4 rounded" />
        <div class="shimmer h-3.5 w-1/2 rounded" />
        <div class="shimmer h-3 w-1/3 rounded" />
        <div class="shimmer h-8 w-full rounded-full" />
      </div>
    </div>
  </div>
</template>
