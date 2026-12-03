<script setup lang="ts">
const props = defineProps<{ value: string }>();
const copied = ref(false);

async function copy() {
  try {
    await navigator.clipboard.writeText(props.value);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 1500);
  } catch { /* clipboard tidak tersedia */ }
}
</script>

<template>
  <button class="tap shrink-0 rounded-full border border-brand-teal px-3 py-1.5 text-[12px] font-700 text-brand-teal" @click="copy">
    {{ copied ? 'Tersalin' : 'Salin' }}
  </button>
</template>
