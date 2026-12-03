<script setup lang="ts">
import type { Category } from '@cbm/shared';

withDefaults(defineProps<{ categories: Category[]; stagger?: boolean }>(), { stagger: true });
</script>

<template>
  <ul class="no-scrollbar flex gap-4 overflow-x-auto px-3 py-1 lg:grid lg:grid-cols-7 lg:gap-6 lg:overflow-visible lg:px-0 lg:py-2">
    <li
      v-for="(c, i) in categories"
      :key="c.id"
      class="reveal shrink-0"
      :style="stagger ? { animationDelay: `${Math.min(i, 12) * 40}ms` } : undefined"
    >
      <NuxtLink
        :to="`/kategori/${c.slug}`"
        class="tap flex w-16 flex-col items-center gap-1.5 focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none rounded lg:w-full lg:gap-3 lg:transition lg:duration-200 lg:ease-out lg:hover:-translate-y-1 lg:hover:scale-105"
      >
        <span
          class="flex h-16 w-16 items-center justify-center rounded-full lg:h-20 lg:w-20"
          :style="{ backgroundColor: c.color || '#D9E3C8' }"
        >
          <CategoryIcon :name="c.icon" :size="30" :image="c.icon_image" />
        </span>
        <span class="text-center text-[11px] font-600 leading-tight text-ink lg:text-[13px]">{{ c.name }}</span>
      </NuxtLink>
    </li>
  </ul>
</template>
