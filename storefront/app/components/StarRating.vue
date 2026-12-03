<script setup lang="ts">
withDefaults(defineProps<{ rating: number; count?: number; size?: number }>(), { count: 0, size: 13 });
</script>

<template>
  <span class="flex items-center gap-1">
    <span class="flex" role="img" :aria-label="`Rating ${rating} dari 5`">
      <svg v-for="i in 5" :key="i" :width="size" :height="size" viewBox="0 0 24 24" :fill="i <= Math.round(rating) ? '#E8A13A' : '#E6ECEC'"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" /></svg>
    </span>
    <span class="text-[11px] text-muted">{{ rating.toFixed(1) }}</span>
    <span v-if="count" class="text-[11px] text-muted">({{ count }})</span>
  </span>
</template>
