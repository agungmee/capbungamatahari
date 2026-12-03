<script setup lang="ts">
import { useToastStore } from '@/stores/toast';
import AppIcon from './AppIcon.vue';

const toast = useToastStore();

const TONE: Record<string, string> = {
  success: 'border-l-ok text-ok',
  error: 'border-l-bad text-bad',
  info: 'border-l-teal text-teal',
};
</script>

<template>
  <div class="pointer-events-none fixed top-4 right-4 z-[70] flex w-[min(360px,calc(100vw-2rem))] flex-col gap-2">
    <TransitionGroup name="toast">
      <div
        v-for="item in toast.items"
        :key="item.id"
        class="pointer-events-auto flex items-start gap-2 rounded-lg border border-line border-l-4 bg-white px-3 py-2.5 text-sm text-ink shadow-card"
        :class="TONE[item.type]"
        role="status"
      >
        <AppIcon
          :name="item.type === 'error' ? 'alert' : item.type === 'success' ? 'check' : 'refresh'"
          :size="16"
          class="mt-0.5"
        />
        <span class="flex-1 text-ink">{{ item.message }}</span>
        <button type="button" class="text-muted hover:text-ink" aria-label="Tutup" @click="toast.dismiss(item.id)">
          <AppIcon name="close" :size="14" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
  transition: all 0.22s var(--ease-out-soft);
}
.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}
</style>
