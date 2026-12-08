<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';

import type { AdminProductRow, ImportResult } from '@/api/admin-types';
import type { Category, Meta } from '@cbm/shared';

import { ApiError, apiDelete, apiDownload, apiGet, apiPost, apiUpload, assetUrl } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import PaginationNav from '@/components/ui/PaginationNav.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import UiModal from '@/components/ui/UiModal.vue';
import HomeOrderModal from '@/components/products/HomeOrderModal.vue';
import { useAuthStore } from '@/stores/auth';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { PRODUCT_STATUS_LABELS } from '@/utils/status';
import { canDelete } from '@/utils/rbac';
import { formatRupiah } from '@cbm/shared';

const PER_PAGE = 20;
const SEARCH_DEBOUNCE_MS = 300;

const router = useRouter();
const auth = useAuthStore();
const confirm = useConfirmStore();
const toast = useToastStore();

const allowDelete = computed(() => canDelete(auth.user?.role));
const homeOrderOpen = ref(false);

/* ---------- Daftar produk ---------- */

const rows = ref<AdminProductRow[]>([]);
const meta = ref<Meta | null>(null);
const loading = ref(true);

const search = ref('');
const searchInput = ref('');
const status = ref('');
const categoryId = ref('');
const lowStock = ref(false);
const page = ref(1);

const lastPage = computed(() => meta.value?.last_page ?? 1);
const total = computed(() => meta.value?.total);
const hasFilters = computed(
  () => search.value !== '' || status.value !== '' || categoryId.value !== '' || lowStock.value,
);

let loadSeq = 0;
async function load() {
  const seq = ++loadSeq;
  loading.value = true;
  try {
    const { data, meta: pageMeta } = await apiGet<AdminProductRow[]>('/admin/products', {
      search: search.value || undefined,
      status: status.value || undefined,
      category_id: categoryId.value || undefined,
      low_stock: lowStock.value ? 1 : undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
    if (seq !== loadSeq) return;
    rows.value = data;
    meta.value = pageMeta ?? null;
  } catch (error) {
    if (seq !== loadSeq) return;
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat produk.', 'error');
  } finally {
    if (seq === loadSeq) loading.value = false;
  }
}

/** Semua filter mengembalikan ke halaman 1 (PRD §8.5). */
function applyFilter() {
  page.value = 1;
  load();
}

function goToPage(next: number) {
  page.value = next;
  load();
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;
function onSearchInput() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    search.value = searchInput.value.trim();
    applyFilter();
  }, SEARCH_DEBOUNCE_MS);
}

onUnmounted(() => clearTimeout(searchTimer));

/* ---------- Opsi kategori (pohon -> flat) ---------- */

interface CategoryOption {
  id: number;
  label: string;
}

function flattenCategories(nodes: Category[], prefix = ''): CategoryOption[] {
  const options: CategoryOption[] = [];
  for (const node of nodes) {
    const label = `${prefix}${node.name}`;
    options.push({ id: node.id, label });
    if (node.children?.length) options.push(...flattenCategories(node.children, `${label} / `));
  }
  return options;
}

const categoryOptions = ref<CategoryOption[]>([]);

async function loadCategories() {
  try {
    const { data } = await apiGet<Category[]>('/admin/categories');
    categoryOptions.value = flattenCategories(data);
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat kategori.', 'error');
  }
}

/* ---------- Aksi baris ---------- */

function editProduct(row: AdminProductRow) {
  router.push(`/produk/${row.edit_key}`);
}

function goCreate() {
  router.push('/produk/baru');
}

async function duplicateProduct(row: AdminProductRow) {
  try {
    await apiPost(`/admin/products/${row.id}/duplicate`);
    toast.push(`Produk "${row.name}" berhasil diduplikasi`, 'success');
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menduplikasi produk.', 'error');
  }
}

async function deleteProduct(row: AdminProductRow) {
  const agreed = await confirm.ask({
    title: 'Hapus produk?',
    message: `Produk "${row.name}" akan dihapus permanen.`,
    confirmText: 'Hapus',
    danger: true,
  });
  if (!agreed) return;
  try {
    await apiDelete(`/admin/products/${row.id}`);
    toast.push(`Produk "${row.name}" dihapus`, 'success');
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus produk.', 'error');
  }
}

/* ---------- Ekspor / Impor CSV ---------- */

const exporting = ref(false);
async function exportCsv() {
  exporting.value = true;
  try {
    await apiDownload('/admin/products/export');
    toast.push('File CSV produk diunduh', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal mengunduh file CSV.', 'error');
  } finally {
    exporting.value = false;
  }
}

const importOpen = ref(false);
const importInput = ref<HTMLInputElement | null>(null);
const importFile = ref<File | null>(null);
const importError = ref('');
const importing = ref(false);
const importResult = ref<ImportResult | null>(null);

function openImport() {
  importFile.value = null;
  importError.value = '';
  importResult.value = null;
  if (importInput.value) importInput.value.value = '';
  importOpen.value = true;
}

function onImportFileSelected(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0] ?? null;
  importResult.value = null;
  if (!file) {
    importFile.value = null;
    importError.value = 'File CSV wajib dipilih.';
    return;
  }
  if (!file.name.toLowerCase().endsWith('.csv')) {
    importFile.value = null;
    importError.value = 'File harus berformat .csv.';
    return;
  }
  importFile.value = file;
  importError.value = '';
}

async function submitImport() {
  if (!importFile.value) {
    importError.value = 'File CSV wajib dipilih.';
    return;
  }
  importing.value = true;
  const formData = new FormData();
  formData.append('file', importFile.value);
  try {
    const { data } = await apiUpload<ImportResult>('/admin/products/import', formData);
    importResult.value = data;
    importError.value = '';
    toast.push(`Berhasil impor ${data.imported} baris`, 'success');
    await load();
  } catch (error) {
    if (error instanceof ApiError && error.status === 422) {
      importError.value = error.fieldErrors.file ?? error.message;
    } else {
      toast.push(error instanceof ApiError ? error.message : 'Gagal mengimpor file CSV.', 'error');
    }
  } finally {
    importing.value = false;
  }
}

onMounted(() => {
  load();
  loadCategories();
});
</script>

<template>
  <div>
    <PageHeader title="Produk" subtitle="Kelola katalog produk toko">
      <template #actions>
        <button type="button" class="btn btn-outline" @click="homeOrderOpen = true">
          <AppIcon name="sort" :size="16" />
          Urutan Beranda
        </button>
        <button type="button" class="btn btn-outline" :disabled="exporting" @click="exportCsv">
          <AppIcon name="download" :size="16" :class="{ 'animate-pulse': exporting }" />
          Ekspor CSV
        </button>
        <button type="button" class="btn btn-outline" @click="openImport">
          <AppIcon name="upload" :size="16" />
          Impor CSV
        </button>
        <button type="button" class="btn btn-primary" @click="goCreate">
          <AppIcon name="plus" :size="16" />
          Tambah Produk
        </button>
      </template>
    </PageHeader>

    <div class="card p-4">
      <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-56 flex-1">
          <FormField label="Cari produk">
            <input
              v-model="searchInput"
              type="search"
              class="input"
              placeholder="Nama atau slug produk"
              @input="onSearchInput"
            />
          </FormField>
        </div>
        <div class="w-40">
          <FormField label="Status">
            <select v-model="status" class="select" @change="applyFilter">
              <option value="">Semua status</option>
              <option v-for="(label, key) in PRODUCT_STATUS_LABELS" :key="key" :value="key">
                {{ label }}
              </option>
            </select>
          </FormField>
        </div>
        <div class="w-56">
          <FormField label="Kategori">
            <select v-model="categoryId" class="select" @change="applyFilter">
              <option value="">Semua kategori</option>
              <option v-for="option in categoryOptions" :key="option.id" :value="String(option.id)">
                {{ option.label }}
              </option>
            </select>
          </FormField>
        </div>
        <button
          type="button"
          class="chip gap-1.5 py-1.5"
          :class="{ 'chip-on': lowStock }"
          :aria-pressed="lowStock"
          @click="lowStock = !lowStock; applyFilter()"
        >
          <AppIcon name="alert" :size="14" />
          Stok menipis
        </button>
      </div>
    </div>

    <div v-if="loading" class="card mt-4" aria-busy="true">
      <SkeletonRows :rows="8" :cols="7" />
    </div>

    <div v-else-if="rows.length === 0" class="card mt-4">
      <EmptyState
        title="Belum ada produk"
        :message="
          hasFilters
            ? 'Tidak ada produk yang cocok dengan filter saat ini.'
            : 'Tambahkan produk pertama untuk mulai berjualan.'
        "
        icon="cube"
      >
        <template #action>
          <button type="button" class="btn btn-primary" @click="goCreate">
            <AppIcon name="plus" :size="16" />
            Tambah Produk
          </button>
        </template>
      </EmptyState>
    </div>

    <div v-else class="card mt-4">
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th class="th">Gambar</th>
              <th class="th">Nama</th>
              <th class="th">Kategori</th>
              <th class="th">Status</th>
              <th class="th">Harga</th>
              <th class="th">Stok</th>
              <th class="th">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td class="td">
                <img
                  v-if="row.image"
                  :src="assetUrl(row.image)"
                  :alt="row.name"
                  loading="lazy"
                  class="h-10 aspect-[3/4] rounded object-cover"
                />
                <span
                  v-else
                  class="flex h-10 w-10 items-center justify-center rounded bg-paper text-muted"
                >
                  <AppIcon name="cube" :size="18" />
                </span>
              </td>
              <td class="td">
                <p class="font-medium text-ink">{{ row.name }}</p>
                <p class="text-xs text-muted">{{ row.slug }}</p>
              </td>
              <td class="td">{{ row.category?.name ?? '—' }}</td>
              <td class="td">
                <StatusPill :status="row.status" kind="product" />
              </td>
              <td class="td">
                <span class="text-ink">{{ formatRupiah(row.price) }}</span>
                <span v-if="row.sale_price !== null" class="block text-xs text-teal">
                  Promo {{ formatRupiah(row.sale_price) }}
                </span>
              </td>
              <td class="td">
                <span :class="row.stock === 0 ? 'font-semibold text-bad' : 'text-ink'">
                  {{ row.stock }}
                </span>
              </td>
              <td class="td">
                <div class="flex items-center gap-1">
                  <button
                    type="button"
                    class="btn btn-ghost btn-sm !px-2"
                    title="Edit produk"
                    aria-label="Edit produk"
                    @click="editProduct(row)"
                  >
                    <AppIcon name="pencil" :size="16" />
                  </button>
                  <button
                    type="button"
                    class="btn btn-ghost btn-sm !px-2"
                    title="Duplikat produk"
                    aria-label="Duplikat produk"
                    @click="duplicateProduct(row)"
                  >
                    <AppIcon name="copy" :size="16" />
                  </button>
                  <button
                    v-if="allowDelete"
                    type="button"
                    class="btn btn-ghost btn-sm !px-2 !text-bad"
                    title="Hapus produk"
                    aria-label="Hapus produk"
                    @click="deleteProduct(row)"
                  >
                    <AppIcon name="trash" :size="16" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <PaginationNav
      v-if="!loading"
      :page="page"
      :last-page="lastPage"
      :total="total"
      :per-page="PER_PAGE"
      @change="goToPage"
    />

    <UiModal :open="importOpen" title="Impor Produk dari CSV" size="lg" @close="importOpen = false">
      <template v-if="importResult">
        <p class="text-sm font-medium text-ink">
          Berhasil impor: {{ importResult.imported }} baris
        </p>
        <template v-if="importResult.errors.length > 0">
          <p class="section-title mt-4">Baris yang gagal</p>
          <div class="table-wrap mt-2 rounded-lg border border-line">
            <table class="table">
              <thead>
                <tr>
                  <th class="th">Baris</th>
                  <th class="th">Alasan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(rowError, index) in importResult.errors" :key="index">
                  <td class="td">{{ rowError.line }}</td>
                  <td class="td">{{ rowError.reason }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </template>
      <FormField v-else label="File CSV" required :error="importError">
        <input
          ref="importInput"
          type="file"
          accept=".csv"
          class="input"
          @change="onImportFileSelected"
        />
      </FormField>
      <template #footer>
        <button type="button" class="btn btn-outline" @click="importOpen = false">Tutup</button>
        <button
          v-if="!importResult"
          type="button"
          class="btn btn-primary"
          :disabled="importing"
          @click="submitImport"
        >
          <AppIcon name="upload" :size="16" :class="{ 'animate-pulse': importing }" />
          {{ importing ? 'Mengimpor…' : 'Impor' }}
        </button>
      </template>
    </UiModal>

    <HomeOrderModal :open="homeOrderOpen" @close="homeOrderOpen = false" />
  </div>
</template>
