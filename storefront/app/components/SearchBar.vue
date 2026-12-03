<script setup lang="ts">
withDefaults(
  defineProps<{ autofocus?: boolean; modelValue?: string; disabled?: boolean; placeholder?: string }>(),
  { autofocus: false, modelValue: '', disabled: false, placeholder: 'Cari bumbu, sambal, atau rempah...' },
);
const emit = defineEmits<{ 'update:modelValue': [string]; submit: [string] }>();
</script>

<template>
  <form
    class="flex items-center gap-2 rounded-full bg-surface px-3 py-2 shadow-card"
    role="search"
    @submit.prevent="emit('submit', modelValue)"
  >
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6B7B7C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8" /><path d="M21 21l-4.35-4.35" /></svg>
    <input
      :value="modelValue"
      :autofocus="autofocus"
      :disabled="disabled"
      type="search"
      enterkeyhint="search"
      :placeholder="placeholder"
      class="w-full bg-transparent text-[16px] text-ink outline-none placeholder:text-muted disabled:cursor-pointer"
      @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
    />
    <span
      v-if="disabled"
      class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-teal"
      aria-hidden="true"
    >
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
    </span>
    <button
      v-else-if="modelValue"
      type="button"
      class="tap flex h-6 w-6 items-center justify-center rounded-full bg-line"
      aria-label="Bersihkan"
      @click="emit('update:modelValue', '')"
    >
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#6B7B7C" stroke-width="3" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12" /></svg>
    </button>
  </form>
</template>
