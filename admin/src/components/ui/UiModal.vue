<script setup lang="ts">
import { onUnmounted, watch } from 'vue';

import AppIcon from './AppIcon.vue';

const props = withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    size?: 'sm' | 'md' | 'lg';
    closeOnBackdrop?: boolean;
  }>(),
  { size: 'md', closeOnBackdrop: true },
);

const emit = defineEmits<{ close: [] }>();

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && props.open) emit('close');
}

watch(
  () => props.open,
  (open) => {
    if (open) document.addEventListener('keydown', onKeydown);
    else document.removeEventListener('keydown', onKeydown);
  },
);
onUnmounted(() => document.removeEventListener('keydown', onKeydown));

const SIZE_CLASS: Record<string, string> = {
  sm: 'sm:max-w-md',
  md: 'sm:max-w-lg',
  lg: 'sm:max-w-3xl',
};
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
      @click.self="closeOnBackdrop && emit('close')"
    >
      <div class="absolute inset-0 bg-ink/45"></div>
      <div
        class="relative w-full bg-white shadow-sheet sm:w-auto sm:rounded-2xl"
        :class="SIZE_CLASS[size]"
        role="dialog"
        aria-modal="true"
        :aria-label="title"
      >
        <header
          class="flex items-center justify-between gap-3 border-b border-line px-5 py-3.5"
        >
          <h2 class="text-base font-semibold text-ink">{{ title }}</h2>
          <button
            type="button"
            class="btn btn-ghost btn-sm !px-2"
            aria-label="Tutup"
            @click="emit('close')"
          >
            <AppIcon name="close" :size="18" />
          </button>
        </header>
        <div class="max-h-[75vh] overflow-y-auto px-5 py-4">
          <slot />
        </div>
        <footer
          v-if="$slots.footer"
          class="flex flex-wrap justify-end gap-2 border-t border-line px-5 py-3.5"
        >
          <slot name="footer" />
        </footer>
      </div>
    </div>
  </Teleport>
</template>
