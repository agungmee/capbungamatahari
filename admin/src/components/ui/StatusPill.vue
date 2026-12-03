<script setup lang="ts">
import type { StatusKind } from '@/utils/status';
import { statusLabel, statusTone } from '@/utils/status';

withDefaults(
  defineProps<{
    status: string;
    kind?: StatusKind;
  }>(),
  { kind: 'order' },
);
</script>

<template>
  <span class="badge" :class="statusTone(status, kind)">{{ statusLabel(status, kind) }}</span>
</template>
