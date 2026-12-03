<script setup lang="ts">
withDefaults(defineProps<{ title?: string; modelValue: boolean }>(), { title: '' });
const emit = defineEmits<{ 'update:modelValue': [boolean] }>();

function close() {
  emit('update:modelValue', false);
}
</script>

<template>
  <Teleport to="body">
    <Transition name="backdrop">
      <div v-if="modelValue" class="fixed inset-0 z-50 bg-ink/40 backdrop-blur-[2px]" @click="close" />
    </Transition>
    <Transition name="sheet">
      <div
        v-if="modelValue"
        class="fixed inset-x-0 bottom-0 z-50 mx-auto max-h-[85dvh] w-full max-w-[520px] overflow-hidden rounded-t-lg bg-surface pb-safe shadow-sheet"
        role="dialog"
        aria-modal="true"
      >
        <div class="flex items-center justify-between px-4 pb-2 pt-3">
          <span class="mx-auto h-1 w-10 rounded-full bg-line" />
        </div>
        <div v-if="title" class="flex items-center justify-between px-4 pb-3">
          <h2 class="heading-font text-[17px] font-700 text-ink">{{ title }}</h2>
          <button class="tap -mr-1 flex h-8 w-8 items-center justify-center rounded-full bg-line" aria-label="Tutup" @click="close">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#736E64" stroke-width="2.5" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12" /></svg>
          </button>
        </div>
        <div class="max-h-[calc(85dvh-70px)] overflow-y-auto px-4 pb-4">
          <slot />
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
