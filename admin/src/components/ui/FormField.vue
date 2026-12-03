<script setup lang="ts">
withDefaults(
  defineProps<{
    label: string;
    error?: string | null;
    hint?: string;
    required?: boolean;
  }>(),
  { error: null },
);
</script>

<template>
  <label class="block">
    <span class="label">
      {{ label }}
      <span v-if="required" class="text-bad">*</span>
    </span>
    <slot />
    <span v-if="error" class="field-err">{{ error }}</span>
    <span v-else-if="hint" class="field-hint">{{ hint }}</span>
  </label>
</template>
