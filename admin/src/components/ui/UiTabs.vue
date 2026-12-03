<script setup lang="ts">
export interface TabDef {
  key: string;
  label: string;
  badge?: string | number;
}

defineProps<{ tabs: TabDef[]; modelValue: string }>();
defineEmits<{ 'update:modelValue': [key: string] }>();
</script>

<template>
  <div class="flex gap-1 overflow-x-auto border-b border-line">
    <button
      v-for="tab in tabs"
      :key="tab.key"
      type="button"
      class="relative -mb-px shrink-0 border-b-2 px-4 py-2.5 text-sm font-medium transition-colors"
      :class="
        modelValue === tab.key
          ? 'border-teal text-teal-dark'
          : 'border-transparent text-muted hover:text-ink'
      "
      @click="$emit('update:modelValue', tab.key)"
    >
      {{ tab.label }}
      <span
        v-if="tab.badge !== undefined && tab.badge !== ''"
        class="badge bg-paper ml-1 text-muted"
      >
        {{ tab.badge }}
      </span>
    </button>
  </div>
</template>
