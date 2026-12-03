<script setup lang="ts">
import { ICONS, type IconName } from './icons';

withDefaults(
  defineProps<{
    name: IconName;
    size?: number;
    stroke?: number;
  }>(),
  { size: 20, stroke: 1.7 },
);
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    :stroke-width="stroke"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    class="shrink-0"
    v-html="ICONS[name]"
  />
</template>
