<script setup lang="ts">
/**
 * Daftar halaman statis — contract: GET/DELETE /admin/pages.
 * `?search=` tidak dirinci contract; dikirim ke server sekaligus difilter lokal.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';

import type { StaticPage } from '@/api/admin-types';
import type { Meta } from '@cbm/shared';
import { ApiError, apiDelete, apiGet } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import PaginationNav from '@/components/ui/PaginationNav.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import { useAuthStore } from '@/stores/auth';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { canDelete } from '@/utils/rbac';
import { formatDateTime } from '@cbm/shared';

const router = useRouter();
const toast = useToastStore();
const confirm = useConfirmStore();
const auth = useAuthStore();

const allowDelete = computed(() => canDelete(auth.user?.role));

const rows = ref<StaticPage[]>([]);
const loading = ref(true);
const loadError = ref('');
const page = ref(1);
const meta = ref<Meta | null>(null);

const searchInput = ref('');
const search = ref('');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(searchInput, (value) => {
  if (searchTimer !== undefined) clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    search.value = value.trim();
    page.value = 1;
    void load();
  }, 300);
});

const visibleRows = computed<StaticPage[]>(() => {
  const keyword = search.value.toLowerCase();
  if (!keyword) return rows.value;
  return rows.value.filter(
    (row) =>
      row.title.toLowerCase().includes(keyword) || row.slug.toLowerCase().includes(keyword),
  );
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = '';
  try {
    const { data, meta: responseMeta } = await apiGet<StaticPage[]>('/admin/pages', {
      page: page.value,
      search: search.value || undefined,
    });
    rows.value = data;
    meta.value = responseMeta ?? null;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat halaman.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

function goPage(next: number): void {
  page.value = next;
  void load();
}

function resetSearch(): void {
  searchInput.value = '';
  search.value = '';
  page.value = 1;
  void load();
}

async function remove(row: StaticPage): Promise<void> {
  const approved = await confirm.ask({
    title: 'Hapus halaman?',
    message: `Halaman "${row.title}" (${row.slug}) akan dihapus permanen.`,
    danger: true,
    confirmText: 'Ya, hapus',
  });
  if (!approved) return;
  try {
    await apiDelete(`/admin/pages/${row.id}`);
    toast.push('Halaman dihapus', 'success');
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus halaman.', 'error');
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader title="Halaman Statis" subtitle="Konten tetap seperti syarat ketentuan dan privasi">
      <template #actions>
        <button type="button" class="btn btn-outline" :disabled="loading" @click="load">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
        <button type="button" class="btn btn-primary" @click="router.push('/halaman/baru')">
          <AppIcon name="plus" :size="16" />
          Tambah Halaman
        </button>
      </template>
    </PageHeader>

    <div class="mb-4 flex flex-wrap items-center gap-3">
      <div class="relative w-full sm:w-72">
        <AppIcon
          name="search"
          :size="16"
          class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted"
        />
        <input
          v-model="searchInput"
          type="search"
          class="input pl-9"
          placeholder="Cari judul atau slug"
          aria-label="Cari halaman"
        />
      </div>
    </div>

    <div v-if="loadError && !loading" class="card flex flex-col items-center gap-3 p-8 text-center">
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else-if="loading" class="card" aria-busy="true">
      <SkeletonRows :rows="6" :cols="4" />
    </div>

    <div v-else-if="rows.length === 0" class="card">
      <EmptyState
        v-if="search"
        title="Tidak ditemukan"
        message="Tidak ada halaman yang cocok dengan pencarian."
      >
        <template #action>
          <button type="button" class="btn btn-outline btn-sm" @click="resetSearch">
            Bersihkan pencarian
          </button>
        </template>
      </EmptyState>
      <EmptyState
        v-else
        title="Belum ada halaman"
        message="Buat halaman statis pertama, misalnya syarat ketentuan."
        icon="document"
      >
        <template #action>
          <button type="button" class="btn btn-primary" @click="router.push('/halaman/baru')">
            <AppIcon name="plus" :size="16" />
            Tambah Halaman
          </button>
        </template>
      </EmptyState>
    </div>

    <div v-else class="card">
      <EmptyState
        v-if="visibleRows.length === 0"
        title="Tidak ditemukan"
        message="Tidak ada halaman yang cocok dengan pencarian pada daftar ini."
      >
        <template #action>
          <button type="button" class="btn btn-outline btn-sm" @click="resetSearch">
            Bersihkan pencarian
          </button>
        </template>
      </EmptyState>

      <div v-else class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th class="th">Judul</th>
              <th class="th">Slug</th>
              <th class="th">Diperbarui</th>
              <th class="th text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in visibleRows" :key="row.id">
              <td class="td font-medium text-ink">{{ row.title }}</td>
              <td class="td font-mono text-xs text-muted">{{ row.slug }}</td>
              <td class="td">
                <span class="block text-ink">
                  {{ row.updated_at ? formatDateTime(row.updated_at) : '—' }}
                </span>
                <span v-if="row.updated_by" class="text-xs text-muted">
                  oleh {{ row.updated_by }}
                </span>
              </td>
              <td class="td">
                <div class="flex flex-wrap justify-end gap-2">
                  <button
                    type="button"
                    class="btn btn-outline btn-sm"
                    @click="router.push('/halaman/' + row.id)"
                  >
                    <AppIcon name="pencil" :size="14" />
                    Edit
                  </button>
                  <button
                    v-if="allowDelete"
                    type="button"
                    class="btn btn-ghost btn-sm text-bad"
                    @click="remove(row)"
                  >
                    <AppIcon name="trash" :size="14" />
                    Hapus
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="meta" class="border-t border-line px-4">
        <PaginationNav
          :page="page"
          :last-page="meta.last_page ?? 1"
          :total="meta.total"
          :per-page="meta.per_page"
          @change="goPage"
        />
      </div>
    </div>
  </div>
</template>
