<script setup lang="ts">
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';

import AppSidebar from './AppSidebar.vue';
import AppTopbar from './AppTopbar.vue';

const route = useRoute();
const mobileOpen = ref(false);

// Pindah halaman -> tutup drawer mobile.
watch(
  () => route.fullPath,
  () => {
    mobileOpen.value = false;
  },
);
</script>

<template>
  <div class="min-h-screen bg-paper">
    <AppSidebar :mobile-open="mobileOpen" @close="mobileOpen = false" />
    <div class="flex min-h-screen flex-col lg:pl-64">
      <AppTopbar @toggle="mobileOpen = !mobileOpen" />
      <main class="mx-auto w-full max-w-[1440px] flex-1 px-4 py-6 sm:px-6">
        <router-view />
      </main>
    </div>
  </div>
</template>
