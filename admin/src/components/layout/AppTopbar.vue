<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/ui/AppIcon.vue';
import { pageTitleFor } from '@/navigation';
import { useAuthStore } from '@/stores/auth';
import { ROLE_LABELS } from '@/utils/rbac';

const emit = defineEmits<{ toggle: [] }>();

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const title = computed(() => pageTitleFor(route.path));
const roleLabel = computed(() => ROLE_LABELS[auth.user?.role ?? ''] ?? '-');

async function signOut() {
  await auth.logout();
  await router.replace('/login');
}
</script>

<template>
  <div class="sticky top-0 z-30">
    <!-- Aksen kuning tipis khas brand -->
    <div class="h-1.5 bg-brand-yellow"></div>
    <header class="flex h-14 items-center gap-3 border-b border-line bg-white px-4 sm:px-6">
      <button
        type="button"
        class="btn btn-ghost btn-sm !p-2 lg:hidden"
        aria-label="Buka menu"
        @click="emit('toggle')"
      >
        <AppIcon name="menu" :size="20" />
      </button>

      <h1 class="text-sm font-semibold text-ink sm:text-base">{{ title }}</h1>

      <div class="ml-auto flex items-center gap-2 sm:gap-3">
        <div class="hidden text-right leading-tight sm:block">
          <p class="text-sm font-medium text-ink">{{ auth.user?.name }}</p>
          <p class="text-[11px] text-muted">{{ auth.user?.email ?? auth.user?.phone ?? '' }}</p>
        </div>
        <span class="badge border border-teal/30 bg-teal/10 text-teal-dark">
          {{ roleLabel }}
        </span>
        <button type="button" class="btn btn-ghost btn-sm" @click="signOut">
          <AppIcon name="logout" :size="16" />
          <span class="hidden sm:inline">Keluar</span>
        </button>
      </div>
    </header>
  </div>
</template>
