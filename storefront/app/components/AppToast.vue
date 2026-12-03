<script setup lang="ts">
import { useToastStore } from '~/stores/toast';

const store = useToastStore();
const { mobileBottom } = useBottomBarOffset();
</script>

<template>
  <div
    class="pointer-events-none fixed inset-x-0 bottom-[var(--toast-bottom)] z-50 mx-auto flex w-full max-w-[520px] flex-col items-center gap-2 px-4 lg:bottom-6 lg:max-w-lg"
    :style="{ '--toast-bottom': mobileBottom }"
    aria-live="polite"
  >
    <TransitionGroup name="toast">
      <div
        v-for="t in store.toasts"
        :key="t.id"
        class="pointer-events-auto flex max-w-full items-center gap-2 rounded-full px-4 py-2.5 text-[13px] font-600 text-white shadow-card"
        :class="t.type === 'error' ? 'bg-danger' : t.type === 'info' ? 'bg-ink' : 'bg-brand-teal-dark'"
      >
        <svg v-if="t.type === 'success'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5" /></svg>
        <svg v-else-if="t.type === 'error'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" /><path d="M12 8v4M12 16h.01" /></svg>
        <span class="truncate">{{ t.text }}</span>
      </div>
    </TransitionGroup>
  </div>
</template>
