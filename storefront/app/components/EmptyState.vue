<script setup lang="ts">
withDefaults(
  defineProps<{
    title: string;
    description?: string;
    actionLabel?: string;
    actionTo?: string;
    icon?: 'cart' | 'search' | 'box' | 'heart';
  }>(),
  { description: '', actionLabel: '', actionTo: '/', icon: 'box' },
);
</script>

<template>
  <div class="flex flex-col items-center justify-center gap-3 px-8 py-14 text-center">
    <span class="flex h-24 w-24 items-center justify-center rounded-full bg-pastel-mint/40">
      <svg v-if="icon === 'cart'" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" /><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" /></svg>
      <svg v-else-if="icon === 'search'" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8" /><path d="M21 21l-4.35-4.35" /></svg>
      <svg v-else-if="icon === 'heart'" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
      <svg v-else width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" /><polyline points="3.27 6.96 12 12.01 20.73 6.96" /><line x1="12" y1="22.08" x2="12" y2="12" /></svg>
    </span>
    <h3 class="heading-font text-[16px] font-700 text-ink">{{ title }}</h3>
    <p v-if="description" class="max-w-[260px] text-[13px] text-muted">{{ description }}</p>
    <NuxtLink v-if="actionLabel" :to="actionTo" class="tap mt-1 rounded-full bg-brand-teal px-6 py-2.5 text-[14px] font-700 text-white active:bg-brand-teal-dark">{{ actionLabel }}</NuxtLink>
    <slot />
  </div>
</template>
