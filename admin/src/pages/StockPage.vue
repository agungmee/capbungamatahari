<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import type { AdminVariantRow, StockAdjustInput } from '@/api/admin-types';
import type { Meta } from '@cbm/shared';
import { ApiError, apiGet, apiPatch } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import PaginationNav from '@/components/ui/PaginationNav.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { canSeePrices } from '@/utils/rbac';
import { formatRupiah } from '@cbm/shared';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToastStore();

const PER_PAGE = 20;
const REASONS = [
  'Opname fisik',
  'Barang rusak',
  'Hilang',
  'Retur pelanggan',
  'Koreksi sistem',
  'Lainnya',
];

const rows = ref<AdminVariantRow[]>([]);
const meta = ref<Meta | null>(null);
const loading = ref(true);
const searchInput = ref('');
const search = ref('');
/** Dashboard menautkan /stok?low_stock=1 — filter awal diambil dari route.query. */
const lowOnly = ref(route.query.low_stock === '1');
const page = ref(1);

const showPrices = computed(() => canSeePrices(auth.user?.role));
const lastPage = computed(() => meta.value?.last_page ?? 1);
const total = computed(() => meta.value?.total);
const perPage = computed(() => meta.value?.per_page ?? PER_PAGE);
const hasFilters = computed(() => search.value !== '' || lowOnly.value);

async function load() {
  loading.value = true;
  try {
    const { data, meta: pageMeta } = await apiGet<AdminVariantRow[]>('/admin/variants', {
      search: search.value || undefined,
      low_stock: lowOnly.value ? 1 : undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
    rows.value = data;
    meta.value = pageMeta ?? null;
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat data stok.', 'error');
  } finally {
    loading.value = false;
  }
}

let searchTimer: ReturnType<typeof setTimeout> | null = null;

/** Pencarian debounce 300 ms (PRD §8.5) → reset ke halaman 1. */
watch(searchInput, (value) => {
  if (searchTimer) clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    searchTimer = null;
    const next = value.trim();
    if (next === search.value) return;
    search.value = next;
    page.value = 1;
    void load();
  }, 300);
});

function toggleLowStock() {
  lowOnly.value = !lowOnly.value;
  page.value = 1;
  void router.replace({ query: { ...route.query, low_stock: lowOnly.value ? '1' : undefined } });
  void load();
}

function changePage(next: number) {
  page.value = next;
  void load();
}

/**
 * Definisi contract ProductVariant.available (stok bersih > 0) — endpoint list
 * varian tidak mengirim field `available`, jadi diturunkan dari stock - reserved.
 */
function isAvailable(row: AdminVariantRow): boolean {
  return row.stock - (row.reserved_stock ?? 0) > 0;
}

const adjustOpen = ref(false);
const adjusting = ref<AdminVariantRow | null>(null);
const adjustErrors = ref<Record<string, string>>({});
const saving = ref(false);
const adjustForm = reactive({ change: '', reason: '' });

function openAdjust(row: AdminVariantRow) {
  adjusting.value = row;
  adjustForm.change = '';
  adjustForm.reason = '';
  adjustErrors.value = {};
  adjustOpen.value = true;
}

const changeValue = computed<number | null>(() => {
  const raw = adjustForm.change.trim();
  if (raw === '') return null;
  const parsed = Number(raw);
  return Number.isFinite(parsed) ? parsed : null;
});

const previewStock = computed<number | null>(() => {
  const row = adjusting.value;
  const change = changeValue.value;
  if (!row || change === null) return null;
  return row.stock + change;
});

async function submitAdjust() {
  const row = adjusting.value;
  if (!row) return;

  const errors: Record<string, string> = {};
  const change = Number(adjustForm.change.trim());
  if (adjustForm.change.trim() === '') errors.change = 'Perubahan stok wajib diisi.';
  else if (!Number.isFinite(change)) errors.change = 'Perubahan stok harus berupa angka.';
  else if (change === 0) errors.change = 'Perubahan stok tidak boleh 0.';
  const reason = adjustForm.reason.trim();
  if (!reason) errors.reason = 'Alasan wajib diisi.';
  if (Object.keys(errors).length > 0) {
    adjustErrors.value = errors;
    return;
  }

  saving.value = true;
  try {
    await apiPatch(`/admin/variants/${row.id}/stock`, {
      change,
      reason,
    } satisfies StockAdjustInput);
    toast.push('Stok varian diperbarui', 'success');
    adjustOpen.value = false;
    await load();
  } catch (error) {
    if (error instanceof ApiError && error.status === 422) {
      adjustErrors.value = error.fieldErrors;
    } else {
      toast.push(error instanceof ApiError ? error.message : 'Gagal memperbarui stok.', 'error');
    }
  } finally {
    saving.value = false;
  }
}

onMounted(load);
onUnmounted(() => {
  if (searchTimer) clearTimeout(searchTimer);
});
</script>

<template>
  <div>
    <PageHeader title="Stok" subtitle="Penyesuaian stok per varian produk">
      <template #actions>
        <button type="button" class="btn btn-outline" :disabled="loading" @click="load">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
      </template>
    </PageHeader>

    <div class="mb-4 flex flex-wrap items-center gap-3">
      <div
        class="flex w-full items-center gap-2 rounded-lg border border-line bg-white px-3 py-2 transition focus-within:border-teal focus-within:ring-2 focus-within:ring-teal/25 sm:w-72"
      >
        <AppIcon name="search" :size="16" class="shrink-0 text-muted" />
        <input
          v-model="searchInput"
          type="search"
          class="w-full bg-transparent text-sm text-ink outline-none"
          placeholder="Cari produk atau SKU…"
          aria-label="Cari varian"
        />
      </div>
      <button
        type="button"
        class="chip"
        :class="{ 'chip-on': lowOnly }"
        :aria-pressed="lowOnly"
        @click="toggleLowStock"
      >
        <AppIcon name="filter" :size="14" class="mr-1.5" />
        Stok menipis saja
      </button>
    </div>

    <div class="card">
      <SkeletonRows v-if="loading" :rows="8" :cols="8" />

      <EmptyState
        v-else-if="rows.length === 0"
        title="Belum ada varian"
        icon="archive"
        :message="
          hasFilters ? 'Tidak ada varian yang cocok dengan pencarian atau filter saat ini.' : ''
        "
      />

      <template v-else>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th class="th">Produk</th>
                <th class="th">SKU</th>
                <th class="th">Bentuk</th>
                <th class="th">Kemasan</th>
                <th class="th">Stok</th>
                <th class="th">Reserved</th>
                <th class="th">Tersedia</th>
                <th v-if="showPrices" class="th">Harga</th>
                <th class="th">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.id">
                <td class="td">
                  <RouterLink
                    :to="`/produk/${row.product_edit_key}`"
                    class="font-medium text-ink hover:text-teal"
                  >
                    {{ row.product_name }}
                  </RouterLink>
                </td>
                <td class="td font-mono text-xs">{{ row.sku }}</td>
                <td class="td">{{ row.color }}</td>
                <td class="td">{{ row.size }}</td>
                <td class="td">
                  <span class="font-semibold" :class="row.stock === 0 ? 'text-bad' : 'text-ink'">
                    {{ row.stock }}
                  </span>
                  <span v-if="row.stock === 0" class="badge ml-2 bg-bad/12 text-[#b03a30]">
                    Habis
                  </span>
                </td>
                <td class="td">{{ row.reserved_stock ?? 0 }}</td>
                <td class="td">
                  <span
                    class="badge"
                    :class="
                      isAvailable(row)
                        ? 'bg-ok/12 text-[#277a53]'
                        : 'border border-line bg-paper text-muted'
                    "
                  >
                    {{ isAvailable(row) ? 'Ya' : 'Tidak' }}
                  </span>
                </td>
                <td v-if="showPrices" class="td whitespace-nowrap">
                  {{ formatRupiah(row.sale_price ?? row.price) }}
                </td>
                <td class="td">
                  <button type="button" class="btn btn-outline btn-sm" @click="openAdjust(row)">
                    <AppIcon name="archive" :size="14" />
                    Atur Stok
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="px-4">
          <PaginationNav
            :page="page"
            :last-page="lastPage"
            :total="total"
            :per-page="perPage"
            @change="changePage"
          />
        </div>
      </template>
    </div>

    <UiModal :open="adjustOpen" title="Atur Stok" size="sm" @close="adjustOpen = false">
      <div v-if="adjusting" class="space-y-4">
        <div class="rounded-lg bg-paper px-3 py-2.5">
          <p class="text-sm font-semibold text-ink">{{ adjusting.product_name }}</p>
          <p class="mt-0.5 text-xs text-muted">
            SKU {{ adjusting.sku }} · Stok saat ini {{ adjusting.stock }}
          </p>
        </div>

        <FormField label="Perubahan stok" required :error="adjustErrors.change" hint="Angka negatif untuk pengurangan">
          <input
            v-model="adjustForm.change"
            type="number"
            step="1"
            name="change"
            class="input"
            :class="{ 'input-err': adjustErrors.change }"
            placeholder="-2"
          />
        </FormField>

        <p v-if="previewStock !== null" class="text-sm text-ink">
          Stok setelah perubahan:
          <span class="font-semibold">{{ previewStock }}</span>
        </p>

        <FormField label="Alasan" required :error="adjustErrors.reason">
          <input
            v-model="adjustForm.reason"
            type="text"
            name="reason"
            class="input"
            :class="{ 'input-err': adjustErrors.reason }"
            list="stock-reasons"
            placeholder="cth. Opname fisik"
          />
        </FormField>
        <datalist id="stock-reasons">
          <option v-for="reason in REASONS" :key="reason" :value="reason" />
        </datalist>
      </div>

      <template #footer>
        <button type="button" class="btn btn-outline" :disabled="saving" @click="adjustOpen = false">
          Batal
        </button>
        <button
          type="button"
          class="btn btn-primary"
          :disabled="saving || !adjusting"
          @click="submitAdjust"
        >
          <AppIcon v-if="saving" name="refresh" :size="16" class="animate-spin" />
          Simpan penyesuaian
        </button>
      </template>
    </UiModal>
  </div>
</template>
