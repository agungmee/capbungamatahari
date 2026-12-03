<script setup lang="ts">
/** Kartu promo desktop (lg ke atas) — dipasangkan dua kolom di home. */
withDefaults(
  defineProps<{
    title: string;
    description: string;
    ctaLabel?: string;
    to: string;
    tone?: 'mint' | 'peach';
  }>(),
  { ctaLabel: 'Belanja Sekarang', tone: 'mint' },
);
</script>

<template>
  <article
    class="flex items-center justify-between gap-8 rounded-3xl p-10"
    :class="tone === 'mint' ? 'bg-pastel-mint/50' : 'bg-pastel-peach/60'"
  >
    <div class="max-w-md">
      <h3 class="heading-font text-[24px] font-700 text-ink">{{ title }}</h3>
      <p class="mt-2 text-[14px] leading-relaxed text-ink/75">{{ description }}</p>
    </div>
    <NuxtLink
      :to="to"
      class="tap flex h-11 shrink-0 items-center rounded-full bg-brand-teal px-7 text-[14px] font-700 text-white transition-colors hover:bg-brand-teal-dark focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:ring-offset-2 focus-visible:outline-none"
    >
      {{ ctaLabel }}
      <svg class="ml-2" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
    </NuxtLink>
  </article>
</template>
