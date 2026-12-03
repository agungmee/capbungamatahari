<script setup lang="ts">
import AppIcon from './AppIcon.vue';
import type { IconName } from './icons';

withDefaults(
  defineProps<{
    title: string;
    message?: string;
    icon?: IconName;
  }>(),
  { icon: 'search' },
);
</script>

<template>
  <div class="flex flex-col items-center justify-center gap-2 px-6 py-12 text-center">
    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-paper text-muted">
      <AppIcon :name="icon" :size="22" />
    </span>
    <p class="text-sm font-semibold text-ink">{{ title }}</p>
    <p v-if="message" class="max-w-sm text-xs text-muted">{{ message }}</p>
    <div v-if="$slots.action" class="mt-2">
      <slot name="action" />
    </div>
  </div>
</template>
