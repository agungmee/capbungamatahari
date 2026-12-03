<script setup lang="ts">
/**
 * Form campaign flash sale + input produk per campaign.
 * - /flash-sale/baru     : buat campaign (POST), lalu pindah ke mode edit.
 * - /flash-sale/:id      : edit campaign (PUT) + kelola item (POST/PUT/DELETE items).
 * Pemilih produk memakai GET /admin/flash-sales/variants?search=.
 */
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import type { AdminFlashSaleItem, FlashSaleVariantResult } from '@/api/admin-types';
import { ApiError, apiDelete, apiGet, apiPost, apiPut } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { formatRupiah } from '@cbm/shared';

const toast = useToastStore();
const confirm = useConfirmStore();
const route = useRoute();
const router = useRouter();

const campaignId = computed(() => {
  const raw = route.params.id;
  const id = Array.isArray(raw) ? raw[0] : raw;
  return id && id !== 'baru' ? Number(id) : null;
});
const isEdit = computed(() => campaignId.value !== null);

/* ---------- Form campaign ---------- */

interface CampaignForm {
  name: string;
  starts_at: string;
  ends_at: string;
  sort_order: string;
  is_active: boolean;
}

function emptyForm(): CampaignForm {
  return { name: '', starts_at: '', ends_at: '', sort_order: '0', is_active: true };
}

const form = reactive<CampaignForm>(emptyForm());
const formErrors = ref<Record<string, string>>({});
const saving = ref(false);
const loading = ref(isEdit.value);
const loadError = ref('');

/** "2026-10-13T10:00:00+07:00" -> "2026-10-13T10:00" (nilai input datetime-local). */
function toLocalInput(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (value: number): string => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Nilai datetime-local -> ISO8601; '' -> null. */
function toIso(value: string): string | null {
  if (!value) return null;
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? null : date.toISOString();
}

function clearError(field: string): void {
  if (field in formErrors.value) delete formErrors.value[field];
}

async function load(): Promise<void> {
  if (!isEdit.value) return;
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<{
      name: string;
      starts_at: string | null;
      ends_at: string | null;
      sort_order: number;
      is_active: boolean;
    }>(`/admin/flash-sales/${campaignId.value}`);
    form.name = data.name;
    form.starts_at = data.starts_at ? toLocalInput(data.starts_at) : '';
    form.ends_at = data.ends_at ? toLocalInput(data.ends_at) : '';
    form.sort_order = String(data.sort_order);
    form.is_active = data.is_active;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat campaign.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

async function save(): Promise<void> {
  saving.value = true;
  formErrors.value = {};
  const payload = {
    name: form.name.trim(),
    starts_at: toIso(form.starts_at),
    ends_at: toIso(form.ends_at),
    sort_order: Number(form.sort_order) || 0,
    is_active: form.is_active,
  };

  try {
    if (isEdit.value) {
      await apiPut(`/admin/flash-sales/${campaignId.value}`, payload);
      toast.push('Campaign disimpan.', 'success');
    } else {
      const { data } = await apiPost<{ id: number }>('/admin/flash-sales', payload);
      toast.push('Campaign dibuat — lanjut masukkan produk.', 'success');
      await router.replace(`/flash-sale/${data.id}`);
    }
  } catch (error) {
    if (error instanceof ApiError) {
      formErrors.value = error.fieldErrors;
      toast.push(formErrors.value.name ?? error.message, 'error');
    } else {
      toast.push('Gagal menyimpan campaign.', 'error');
    }
  } finally {
    saving.value = false;
  }
}

/* ---------- Item: daftar ---------- */

const items = ref<AdminFlashSaleItem[]>([]);

async function loadItems(): Promise<void> {
  if (!isEdit.value) return;
  try {
    const { data } = await apiGet<{ items: AdminFlashSaleItem[] }>(`/admin/flash-sales/${campaignId.value}`);
    items.value = data.items;
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat produk campaign.', 'error');
  }
}

/* ---------- Item: pencarian varian ---------- */

const searchInput = ref('');
const results = ref<FlashSaleVariantResult[]>([]);
const searching = ref(false);
const searchDone = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(searchInput, (value) => {
  if (searchTimer !== undefined) clearTimeout(searchTimer);
  const term = value.trim();
  if (!term) {
    results.value = [];
    searchDone.value = false;
    return;
  }
  searchTimer = setTimeout(() => void runSearch(term), 300);
});

async function runSearch(term: string): Promise<void> {
  searching.value = true;
  try {
    const { data } = await apiGet<FlashSaleVariantResult[]>('/admin/flash-sales/variants', {
      search: term,
      per_page: 8,
    });
    results.value = data;
    searchDone.value = true;
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal mencari produk.', 'error');
  } finally {
    searching.value = false;
  }
}

/* ---------- Item: tambah / edit ---------- */

interface ItemForm {
  variant_id: number | null;
  product_name: string;
  variant_label: string;
  normal_price: number;
  flash_price: string;
  stock_limit: string;
}

const itemForm = reactive<ItemForm>({
  variant_id: null,
  product_name: '',
  variant_label: '',
  normal_price: 0,
  flash_price: '',
  stock_limit: '10',
});
const editingItem = ref<AdminFlashSaleItem | null>(null);
const itemErrors = ref<Record<string, string>>({});
const savingItem = ref(false);

function pickVariant(v: FlashSaleVariantResult): void {
  itemForm.variant_id = v.id;
  itemForm.product_name = v.product_name;
  itemForm.variant_label = [v.size, v.color].filter(Boolean).join(' · ');
  itemForm.normal_price = v.price;
  itemForm.flash_price = String(v.price);
  itemForm.stock_limit = '10';
  editingItem.value = null;
  itemErrors.value = {};
  searchInput.value = '';
  results.value = [];
  searchDone.value = false;
}

function editItem(item: AdminFlashSaleItem): void {
  editingItem.value = item;
  itemForm.variant_id = item.variant_id;
  itemForm.product_name = item.product.name;
  itemForm.variant_label = [item.variant.size, item.variant.color].filter(Boolean).join(' · ');
  itemForm.normal_price = item.variant.price;
  itemForm.flash_price = String(item.flash_price);
  itemForm.stock_limit = String(item.stock_limit);
  itemErrors.value = {};
  document.getElementById('item-form')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function cancelItemEdit(): void {
  editingItem.value = null;
  itemForm.variant_id = null;
  itemErrors.value = {};
}

function clearItemError(field: string): void {
  if (field in itemErrors.value) delete itemErrors.value[field];
}

async function saveItem(): Promise<void> {
  if (!isEdit.value || itemForm.variant_id === null) return;
  savingItem.value = true;
  itemErrors.value = {};

  const payload = {
    flash_price: Number(itemForm.flash_price) || 0,
    stock_limit: Number(itemForm.stock_limit) || 0,
  };

  try {
    if (editingItem.value) {
      await apiPut(`/admin/flash-sales/${campaignId.value}/items/${editingItem.value.id}`, payload);
      toast.push('Produk diperbarui.', 'success');
    } else {
      await apiPost(`/admin/flash-sales/${campaignId.value}/items`, {
        variant_id: itemForm.variant_id,
        ...payload,
      });
      toast.push('Produk ditambahkan ke campaign.', 'success');
    }
    cancelItemEdit();
    await loadItems();
  } catch (error) {
    if (error instanceof ApiError) {
      itemErrors.value = error.fieldErrors;
      toast.push(Object.values(itemErrors.value)[0] ?? error.message, 'error');
    } else {
      toast.push('Gagal menyimpan produk.', 'error');
    }
  } finally {
    savingItem.value = false;
  }
}

async function removeItem(item: AdminFlashSaleItem): Promise<void> {
  const label = [item.variant.size, item.variant.color].filter(Boolean).join(' · ');
  const ok = await confirm.ask({
    title: 'Hapus produk dari campaign?',
    message: `${item.product.name} (${label}) tidak lagi tampil di flash sale.`,
    confirmText: 'Ya, hapus',
    danger: true,
  });
  if (!ok) return;

  try {
    await apiDelete(`/admin/flash-sales/${campaignId.value}/items/${item.id}`);
    items.value = items.value.filter((row) => row.id !== item.id);
    if (editingItem.value?.id === item.id) cancelItemEdit();
    toast.push('Produk dihapus dari campaign.', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus produk.', 'error');
  }
}

onMounted(() => {
  void load();
  void loadItems();
});

onUnmounted(() => {
  if (searchTimer !== undefined) clearTimeout(searchTimer);
});

function backToList(): void {
  void router.push('/flash-sale');
}
</script>

<template>
  <div>
    <PageHeader
      :title="isEdit ? 'Edit Campaign Flash Sale' : 'Buat Campaign Flash Sale'"
      subtitle="Isi periode campaign, lalu masukkan produk dengan harga flash per campaign."
    >
      <button type="button" class="btn btn-outline" @click="backToList">
        <AppIcon name="chevron-left" :size="16" />
        Kembali
      </button>
    </PageHeader>

    <div v-if="loading" class="card">
      <SkeletonRows :rows="3" :cols="2" />
    </div>

    <div v-else-if="loadError" class="card">
      <EmptyState icon="alert" title="Gagal memuat campaign" :message="loadError">
        <template #action>
          <button type="button" class="btn btn-outline btn-sm" @click="load">Coba lagi</button>
        </template>
      </EmptyState>
    </div>

    <template v-else>
      <!-- Form campaign -->
      <section class="card mb-5">
        <h2 class="mb-4 text-sm font-bold tracking-wide text-ink uppercase">Detail Campaign</h2>
        <form class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="save">
          <div class="sm:col-span-2">
            <FormField label="Nama campaign" required :error="formErrors.name">
              <input
                v-model="form.name"
                type="text"
                class="input"
                :class="{ 'input-err': formErrors.name }"
                placeholder="Contoh: Flash Sale Gajian"
                @input="clearError('name')"
              />
            </FormField>
          </div>

          <FormField label="Mulai" :error="formErrors.starts_at" hint="Kosongkan agar langsung mulai.">
            <input
              v-model="form.starts_at"
              type="datetime-local"
              class="input"
              :class="{ 'input-err': formErrors.starts_at }"
              @input="clearError('starts_at')"
            />
          </FormField>

          <FormField label="Selesai" :error="formErrors.ends_at" hint="Kosongkan agar tidak berakhir.">
            <input
              v-model="form.ends_at"
              type="datetime-local"
              class="input"
              :class="{ 'input-err': formErrors.ends_at }"
              @input="clearError('ends_at')"
            />
          </FormField>

          <FormField label="Urutan tampil" :error="formErrors.sort_order" hint="Lebih kecil tampil lebih awal.">
            <input
              v-model="form.sort_order"
              type="number"
              min="0"
              step="1"
              class="input"
              :class="{ 'input-err': formErrors.sort_order }"
              @input="clearError('sort_order')"
            />
          </FormField>

          <FormField label="Status">
            <span class="flex items-center gap-2 pt-1">
              <input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-teal" />
              <span class="text-sm text-ink">Campaign aktif</span>
            </span>
          </FormField>

          <div class="flex justify-end sm:col-span-2">
            <button type="submit" class="btn btn-primary" :disabled="saving">
              <AppIcon v-if="saving" name="refresh" :size="16" class="animate-spin" />
              {{ saving ? 'Menyimpan…' : isEdit ? 'Simpan Perubahan' : 'Buat Campaign' }}
            </button>
          </div>
        </form>
      </section>

      <!-- Item: produk dalam campaign (hanya mode edit) -->
      <section v-if="isEdit" class="card">
        <div class="mb-4 flex items-center justify-between">
          <h2 class="text-sm font-bold tracking-wide text-ink uppercase">Produk dalam Campaign</h2>
          <span class="badge border border-line bg-paper text-muted">{{ items.length }} produk</span>
        </div>

        <!-- Pencarian & pilihan varian -->
        <FormField
          label="Tambah produk"
          hint="Cari nama produk atau SKU, lalu pilih varian yang akan diflash."
          :error="itemErrors.variant_id"
        >
          <input
            v-model="searchInput"
            type="search"
            class="input"
            placeholder="Cari produk… (mis. saos, minyak, CBM-)"
          />
        </FormField>

        <ul v-if="results.length" class="mt-2 divide-y divide-line rounded-lg border border-line">
          <li
            v-for="v in results"
            :key="v.id"
            class="flex items-center gap-3 p-3"
          >
            <img
              v-if="v.image"
              :src="v.image"
              :alt="v.product_name"
              loading="lazy"
              class="h-10 w-10 shrink-0 rounded bg-paper object-cover"
            />
            <span v-else class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-paper text-muted">
              <AppIcon name="cube" :size="18" />
            </span>
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-semibold text-ink">{{ v.product_name }}</p>
              <p class="truncate text-xs text-muted">
                {{ [v.size, v.color].filter(Boolean).join(' · ') }}
                <template v-if="v.sku"> · SKU {{ v.sku }}</template>
              </p>
            </div>
            <div class="shrink-0 text-right">
              <p class="text-sm font-semibold text-ink">{{ formatRupiah(v.price) }}</p>
              <p class="text-xs text-muted">stok {{ v.stock }}</p>
            </div>
            <button type="button" class="btn btn-outline btn-sm shrink-0" @click="pickVariant(v)">
              <AppIcon name="plus" :size="14" />
              Pilih
            </button>
          </li>
        </ul>
        <p v-else-if="searching" class="mt-2 text-xs text-muted">Mencari…</p>
        <p v-else-if="searchDone" class="mt-2 text-xs text-muted">Produk tidak ditemukan.</p>

        <!-- Form harga flash (setelah varian dipilih / saat edit item) -->
        <form
          v-if="itemForm.variant_id !== null"
          id="item-form"
          class="mt-4 grid gap-4 rounded-lg border border-line bg-paper/40 p-4 sm:grid-cols-3"
          novalidate
          @submit.prevent="saveItem"
        >
          <div class="sm:col-span-3">
            <p class="text-sm font-semibold text-ink">{{ itemForm.product_name }}</p>
            <p class="text-xs text-muted">
              {{ itemForm.variant_label }}
              · Harga normal {{ formatRupiah(itemForm.normal_price) }}
              <template v-if="editingItem"> · mengedit produk yang sudah ada</template>
            </p>
          </div>

          <FormField label="Harga flash" required :error="itemErrors.flash_price">
            <input
              v-model="itemForm.flash_price"
              type="number"
              min="1"
              step="1"
              class="input"
              :class="{ 'input-err': itemErrors.flash_price }"
              @input="clearItemError('flash_price')"
            />
          </FormField>

          <FormField label="Kuota terjual" required :error="itemErrors.stock_limit" hint="Maksimal pcs yang dapat dibeli dengan harga flash.">
            <input
              v-model="itemForm.stock_limit"
              type="number"
              min="1"
              step="1"
              class="input"
              :class="{ 'input-err': itemErrors.stock_limit }"
              @input="clearItemError('stock_limit')"
            />
          </FormField>

          <div class="flex items-end gap-2">
            <button type="submit" class="btn btn-primary" :disabled="savingItem">
              <AppIcon v-if="savingItem" name="refresh" :size="16" class="animate-spin" />
              {{ editingItem ? 'Simpan' : 'Tambahkan' }}
            </button>
            <button v-if="editingItem" type="button" class="btn btn-ghost" @click="cancelItemEdit">
              Batal
            </button>
          </div>
        </form>

        <!-- Daftar item -->
        <div v-if="items.length" class="mt-5 table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th class="th">Produk</th>
                <th class="th">Harga Normal</th>
                <th class="th">Harga Flash</th>
                <th class="th">Kuota</th>
                <th class="th">Terjual</th>
                <th class="th text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in items" :key="item.id">
                <td class="td">
                  <div class="flex items-center gap-3">
                    <img
                      v-if="item.image"
                      :src="item.image"
                      :alt="item.product.name"
                      loading="lazy"
                      class="h-9 w-9 shrink-0 rounded bg-paper object-cover"
                    />
                    <div class="min-w-0">
                      <p class="truncate text-sm font-semibold text-ink">{{ item.product.name }}</p>
                      <p class="truncate text-xs text-muted">
                        {{ [item.variant.size, item.variant.color].filter(Boolean).join(' · ') }}
                      </p>
                    </div>
                  </div>
                </td>
                <td class="td text-muted">{{ formatRupiah(item.variant.price) }}</td>
                <td class="td font-semibold text-[#C1391B]">{{ formatRupiah(item.flash_price) }}</td>
                <td class="td">{{ item.stock_limit }}</td>
                <td class="td">{{ item.sold }}</td>
                <td class="td">
                  <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-outline btn-sm" @click="editItem(item)">
                      <AppIcon name="pencil" :size="14" />
                      Edit
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm text-bad" @click="removeItem(item)">
                      <AppIcon name="trash" :size="14" />
                      Hapus
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <EmptyState
          v-else-if="!searchInput"
          icon="cube"
          title="Belum ada produk"
          message="Cari produk di atas untuk memasukkannya ke campaign ini."
        />
      </section>
    </template>
  </div>
</template>
