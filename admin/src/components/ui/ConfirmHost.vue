<script setup lang="ts">
import { useConfirmStore } from '@/stores/confirm';
import UiModal from './UiModal.vue';

const confirm = useConfirmStore();
</script>

<template>
  <UiModal
    :open="confirm.open"
    :title="confirm.options.title"
    size="sm"
    :close-on-backdrop="false"
    @close="confirm.settle(false)"
  >
    <p class="text-sm whitespace-pre-wrap text-ink">{{ confirm.options.message }}</p>
    <template #footer>
      <button type="button" class="btn btn-outline" @click="confirm.settle(false)">
        {{ confirm.options.cancelText }}
      </button>
      <button
        type="button"
        :class="confirm.options.danger ? 'btn btn-danger' : 'btn btn-primary'"
        @click="confirm.settle(true)"
      >
        {{ confirm.options.confirmText }}
      </button>
    </template>
  </UiModal>
</template>
