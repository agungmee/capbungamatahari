<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';

import { useAuthStore } from '@/stores/auth';
import type { NavItem } from '@/navigation';
import { NAV_ITEMS } from '@/navigation';
import { can } from '@/utils/rbac';
import { apiGet } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';

defineProps<{ mobileOpen: boolean }>();
const emit = defineEmits<{ close: [] }>();

const route = useRoute();
const auth = useAuthStore();

/** Logo dari pengaturan (GET /brand); null = pakai inisial "CBM" default. */
const logoUrl = ref<string | null>(null);
onMounted(() => {
  apiGet<{ logo_url: string | null }>('/brand')
    .then(({ data }) => { logoUrl.value = data?.logo_url || null; })
    .catch(() => { logoUrl.value = null; });
});

/** File logo hilang/404 -> kembali ke kotak inisial CBM (sekali, anti-loop). */
function onLogoError(): void {
  logoUrl.value = null;
}

const visibleItems = computed(() =>
  NAV_ITEMS.filter((item) => can(auth.user?.role, item.page)),
);

function isActive(item: NavItem): boolean {
  if (item.exact) return route.path === item.path;
  return route.path === item.path || route.path.startsWith(`${item.path}/`);
}
</script>

<template>
  <Transition name="backdrop">
    <div
      v-if="mobileOpen"
      class="fixed inset-0 z-40 bg-ink/40 lg:hidden"
      aria-hidden="true"
      @click="emit('close')"
    />
  </Transition>

  <aside
    class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-line bg-white transition-transform duration-200 ease-out lg:translate-x-0"
    :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'"
  >
    <div class="flex h-16 items-center gap-3 border-b-2 border-brand-yellow px-5">
      <img
        v-if="logoUrl"
        :src="logoUrl"
        alt="Logo Cap Bunga Matahari"
        class="h-9 w-9 shrink-0 rounded-lg border border-line bg-white object-contain p-0.5"
        @error="onLogoError"
      />
      <span
        v-else
        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-yellow text-sm font-bold text-ink"
      >
        CBM
      </span>
      <div>
        <p class="text-sm leading-tight font-semibold text-teal-dark">Cap Bunga Matahari</p>
        <p class="text-[11px] leading-tight text-muted">Admin Panel</p>
      </div>
      <button
        type="button"
        class="btn btn-ghost btn-sm !p-1.5 ml-auto lg:hidden"
        aria-label="Tutup menu"
        @click="emit('close')"
      >
        <AppIcon name="close" :size="18" />
      </button>
    </div>

    <nav class="no-scrollbar flex-1 space-y-1 overflow-y-auto px-3 py-4">
      <router-link
        v-for="item in visibleItems"
        :key="item.page"
        :to="item.path"
        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors"
        :class="
          isActive(item)
            ? 'bg-teal/10 text-teal-dark'
            : 'text-muted hover:bg-paper hover:text-ink'
        "
        @click="emit('close')"
      >
        <span
          class="flex h-8 w-8 items-center justify-center rounded-md"
          :class="isActive(item) ? 'bg-teal/15 text-teal' : ''"
        >
          <AppIcon :name="item.icon" :size="18" />
        </span>
        <span class="truncate">{{ item.label }}</span>
        <span v-if="isActive(item)" class="ml-auto h-4 w-1 rounded-full bg-teal"></span>
      </router-link>
    </nav>

    <div class="border-t border-line px-5 py-3 text-[11px] text-muted">
      capbungamatahari.com · admin
    </div>
  </aside>
</template>

<style scoped>
.backdrop-enter-active,
.backdrop-leave-active {
  transition: opacity var(--dur-base) var(--ease-out-soft);
}
.backdrop-enter-from,
.backdrop-leave-to {
  opacity: 0;
}
</style>
