<script setup lang="ts">
import AppIcon from './AppIcon.vue';

withDefaults(
  defineProps<{
    page: number;
    lastPage: number;
    total?: number;
    perPage?: number;
  }>(),
  { total: undefined, perPage: undefined },
);

defineEmits<{ change: [page: number] }>();
</script>

<template>
  <div
    v-if="lastPage > 1 || total !== undefined"
    class="flex flex-wrap items-center justify-between gap-3 px-1 py-3"
  >
    <p class="text-xs text-muted">
      <template v-if="total !== undefined">Total {{ total }} data</template>
      <template v-if="total !== undefined && lastPage > 1"> · </template>
      <template v-if="lastPage > 1">Halaman {{ page }} dari {{ lastPage }}</template>
    </p>
    <div v-if="lastPage > 1" class="flex items-center gap-1">
      <button
        type="button"
        class="btn btn-outline btn-sm"
        :disabled="page <= 1"
        @click="$emit('change', page - 1)"
      >
        <AppIcon name="chevron-left" :size="14" /> Sebelumnya
      </button>
      <button
        type="button"
        class="btn btn-outline btn-sm"
        :disabled="page >= lastPage"
        @click="$emit('change', page + 1)"
      >
        Berikutnya <AppIcon name="chevron-right" :size="14" />
      </button>
    </div>
  </div>
</template>
