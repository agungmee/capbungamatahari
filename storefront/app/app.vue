<script setup lang="ts">
import { ref, onMounted } from 'vue';

const ready = ref(false);
const minShown = ref(false);
const dismissed = ref(false);

onMounted(() => {
  // Pastikan loader tampil minimal 600ms (PRD §8.4)
  setTimeout(() => { minShown.value = true; maybeDismiss(); }, 600);
  maybeDismiss();
});

function maybeDismiss() {
  if (minShown.value && ready.value) dismissed.value = true;
}

useHead({ bodyAttrs: { class: 'cbm' } });
</script>

<template>
  <NuxtLayout>
    <NuxtPage @vue:mounted="ready = true; maybeDismiss()" />
  </NuxtLayout>

  <AppLoader v-if="!dismissed" />
  <AppToast />
  <WhatsAppFab />
</template>
