<script setup lang="ts">
/**
 * Kartu promo lembut — dipakai di beranda: dua kartu di samping banner
 * (desktop) dan dua kartu berdampingan (mobile). Tinggi mengikuti wadah (h-full).
 */
withDefaults(
  defineProps<{
    eyebrow?: string;
    title: string;
    description: string;
    ctaLabel?: string;
    to: string;
    tone?: 'mint' | 'peach' | 'butter';
    icon?: 'leaf' | 'tag';
  }>(),
  { eyebrow: '', ctaLabel: 'Belanja Sekarang', tone: 'mint', icon: 'leaf' },
);

const tones = {
  mint: { bg: 'bg-pastel-mint', blob: 'bg-[#CFE0C6]', icon: 'text-brand-teal' },
  peach: { bg: 'bg-pastel-peach', blob: 'bg-[#F6D3B5]', icon: 'text-[#B5643A]' },
  butter: { bg: 'bg-brand-yellow', blob: 'bg-brand-yellow-deep', icon: 'text-[#8A6A12]' },
} as const;
</script>

<template>
  <NuxtLink
    :to="to"
    class="group relative flex h-full flex-col justify-between overflow-hidden rounded-2xl p-4 transition duration-200 focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:ring-offset-2 focus-visible:outline-none lg:rounded-3xl lg:p-6 lg:hover:-translate-y-0.5 lg:hover:shadow-card-hover"
    :class="tones[tone].bg"
  >
    <!-- Ornamen lingkaran lembut di pojok -->
    <span class="pointer-events-none absolute -right-8 -bottom-10 h-28 w-28 rounded-full opacity-70 lg:-right-6 lg:-bottom-12 lg:h-40 lg:w-40" :class="tones[tone].blob" aria-hidden="true" />
    <span class="pointer-events-none absolute right-6 bottom-6 hidden lg:block" :class="tones[tone].icon" aria-hidden="true">
      <svg v-if="icon === 'leaf'" class="h-7 w-7 lg:h-10 lg:w-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z" /><path d="M2 21c0-3 1.85-5.36 5.08-6" /></svg>
      <svg v-else class="h-7 w-7 lg:h-10 lg:w-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z" /><circle cx="7" cy="7" r="1.5" /></svg>
    </span>

    <div class="relative">
      <p v-if="eyebrow" class="text-[10px] font-700 tracking-[0.12em] text-ink/60 uppercase lg:text-[11px]">{{ eyebrow }}</p>
      <h3 class="heading-font mt-1 text-[15px] leading-snug font-600 text-ink lg:mt-1.5 lg:text-[21px]">{{ title }}</h3>
      <p class="mt-1 line-clamp-2 text-[12px] leading-relaxed text-ink/70 lg:mt-1.5 lg:max-w-[85%] lg:text-[13.5px]">{{ description }}</p>
    </div>
    <span class="relative mt-3 inline-flex items-center gap-1.5 text-[12px] font-700 text-brand-teal-dark lg:text-[14px]">
      {{ ctaLabel }}
      <svg class="transition-transform duration-200 group-hover:translate-x-1" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
    </span>
  </NuxtLink>
</template>
