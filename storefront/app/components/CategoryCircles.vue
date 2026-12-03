<script setup lang="ts">
import type { Category } from '@cbm/shared';

/**
 * Kategori beranda: kartu lembut berwarna tint dari warna kategori (admin),
 * ikon vektor garis (CategoryIcon) — gambar ikon upload tidak dipakai di sini.
 * Warna admin cenderung pekat, jadi dipakai sebagai tint tipis (alpha) agar
 * tetap senada dengan palet lembut. Mobile: scroll horizontal; desktop: grid.
 */
withDefaults(defineProps<{ categories: Category[]; stagger?: boolean }>(), { stagger: true });

function tint(color: string | null | undefined, alpha: string): string {
  const c = color && /^#[0-9a-f]{6}$/i.test(color) ? color : '#E5EEDF';
  return c + alpha;
}
</script>

<template>
  <ul class="no-scrollbar flex gap-3 overflow-x-auto px-3 py-1 lg:grid lg:grid-cols-4 lg:gap-5 lg:overflow-visible lg:px-0">
    <li
      v-for="(c, i) in categories"
      :key="c.id"
      class="reveal w-[38%] max-w-[150px] shrink-0 lg:w-auto lg:max-w-none"
      :style="stagger ? { animationDelay: `${Math.min(i, 12) * 40}ms` } : undefined"
    >
      <NuxtLink
        :to="`/kategori/${c.slug}`"
        class="tap group flex h-full flex-col items-center gap-2 rounded-2xl border border-line/70 p-3 text-center transition duration-200 focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none lg:flex-row lg:gap-4 lg:p-4 lg:text-left lg:hover:-translate-y-0.5 lg:hover:shadow-card-hover"
        :style="{ backgroundColor: tint(c.color, '1F') }"
      >
        <span
          class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/85 text-ink lg:h-16 lg:w-16"
          :style="{ boxShadow: `inset 0 0 0 1px ${tint(c.color, '40')}` }"
        >
          <CategoryIcon :name="c.icon" :size="28" />
        </span>
        <span class="min-w-0">
          <span class="block text-[12px] leading-tight font-600 text-ink lg:text-[15px]">{{ c.name }}</span>
          <span class="mt-1 hidden items-center gap-1 text-[12px] font-600 text-brand-teal lg:flex">
            Lihat produk
            <svg class="transition-transform duration-200 group-hover:translate-x-0.5" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </span>
        </span>
      </NuxtLink>
    </li>
  </ul>
</template>
