<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import type {
  AdminProductDetail,
  AdminProductImage,
  ProductInput,
} from '@/api/admin-types';
import type { Category, ProductStatus } from '@cbm/shared';
import type { TabDef } from '@/components/ui/UiTabs.vue';
import {
  ApiError,
  apiDelete,
  apiGet,
  apiPatch,
  apiPost,
  apiPut,
  apiUpload,
  assetUrl,
} from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import UiTabs from '@/components/ui/UiTabs.vue';
import { useAuthStore } from '@/stores/auth';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { canDelete } from '@/utils/rbac';
import { PRODUCT_STATUS_LABELS } from '@/utils/status';
import { formatRupiah } from '@cbm/shared';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const confirm = useConfirmStore();
const toast = useToastStore();

/** Route param dinormaliskan; mode edit aktif bila id ada. */
function normalizeRouteId(raw: string | string[] | undefined): string {
  if (Array.isArray(raw)) return raw[0] ?? '';
  return raw ?? '';
}

const productId = computed(() => normalizeRouteId(route.params.id));
const isEdit = computed(() => productId.value !== '');
// productId = edit_key (kunci acak utk URL); id numerik hanya dipakai utk
// aksi mutasi (PUT/DELETE/upload) dari respons detail.
const detailId = ref<number | null>(null);
const allowDelete = computed(() => canDelete(auth.user?.role));

/* ---------- State form ---------- */

const form = reactive({
  name: '',
  slug: '',
  category_id: '',
  description: '',
  material: '',
  care_instructions: '',
  tagsText: '',
  status: 'draft',
  weight_gram: '',
  seo_title: '',
  seo_description: '',
});

interface VariantRow {
  key: number;
  sku: string;
  color: string;
  size: string;
  price: string;
  sale_price: string;
  sale_starts_at: string;
  sale_ends_at: string;
  stock: string;
  /** Berat varian (gram) — kosong = ikut berat produk. */
  weight_gram: string;
}

let rowKey = 0;
const variants = ref<VariantRow[]>([]);
const images = ref<AdminProductImage[]>([]);

const activeTab = ref('info');
const tabs = computed<TabDef[]>(() => [
  { key: 'info', label: 'Info Dasar' },
  { key: 'gambar', label: 'Media' },
  { key: 'varian', label: 'Varian', badge: variants.value.length || undefined },
  { key: 'harga', label: 'Harga & Berat' },
  { key: 'seo', label: 'SEO' },
]);

const pageTitle = computed(() => (isEdit.value ? 'Edit Produk' : 'Produk Baru'));

/* ---------- Kategori (pohon -> datar) ---------- */

interface CategoryOption {
  id: number;
  label: string;
  depth: number;
}

function flattenCategories(list: Category[], depth = 0, out: CategoryOption[] = []): CategoryOption[] {
  for (const category of list) {
    out.push({ id: category.id, label: category.name, depth });
    if (category.children?.length) flattenCategories(category.children, depth + 1, out);
  }
  return out;
}

const categoryOptions = ref<CategoryOption[]>([]);

const statusOptions = Object.entries(PRODUCT_STATUS_LABELS).map(([key, label]) => ({ key, label }));

/* ---------- Muat data ---------- */

const loading = ref(false);
const loadError = ref('');

/** ISO backend -> nilai input datetime-local (lokal). */
function isoToLocalInput(iso: string | null | undefined): string {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (value: number) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Nilai datetime-local -> string yang dikirim backend (dengan detik). */
function localInputToApi(value: string): string | null {
  if (!value) return null;
  return value.length === 16 ? `${value}:00` : value;
}

function applyDetail(detail: AdminProductDetail) {
  detailId.value = detail.id;
  form.name = detail.name;
  form.slug = detail.slug ?? '';
  form.category_id = String(detail.category_id);
  form.description = detail.description;
  form.material = detail.material;
  form.care_instructions = detail.care_instructions;
  form.tagsText = (detail.tags ?? []).join(', ');
  form.status = detail.status;
  form.weight_gram = String(detail.weight_gram);
  form.seo_title = detail.meta?.seo_title ?? '';
  form.seo_description = detail.meta?.seo_description ?? '';
  variants.value = (detail.variants ?? []).map((variant) => ({
    key: ++rowKey,
    sku: variant.sku,
    color: variant.color,
    size: variant.size,
    price: String(variant.price),
    sale_price: variant.sale_price === null || variant.sale_price === undefined ? '' : String(variant.sale_price),
    // Jendela promo per varian; fallback ke jendela level produk yang diekspos detail API.
    sale_starts_at: isoToLocalInput(variant.sale_starts_at ?? detail.sale_starts_at),
    sale_ends_at: isoToLocalInput(variant.sale_ends_at ?? detail.sale_ends_at),
    stock: String(variant.stock),
    weight_gram: variant.weight_gram === null || variant.weight_gram === undefined ? '' : String(variant.weight_gram),
  }));
  images.value = [...(detail.images ?? [])].sort((a, b) => a.sort_order - b.sort_order);
}

async function loadAll() {
  loading.value = true;
  loadError.value = '';
  try {
    const [categoriesRes, detailRes] = await Promise.all([
      apiGet<Category[]>('/admin/categories'),
      isEdit.value
        ? apiGet<AdminProductDetail>(`/admin/products/${productId.value}`)
        : Promise.resolve(null),
    ]);
    categoryOptions.value = flattenCategories(categoriesRes.data ?? []);
    if (detailRes) applyDetail(detailRes.data);
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat data produk.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  void loadAll();
});

// Create sukses -> router.replace('/produk/{id'): muat ulang agar tab Gambar aktif.
watch(productId, () => {
  if (productId.value) void loadAll();
});

/* ---------- Validasi & payload ---------- */

const fieldErrors = ref<Record<string, string>>({});
const saveBanner = ref('');

function err(key: string): string | undefined {
  return fieldErrors.value[key];
}

function variantError(index: number, field: string): string | undefined {
  return fieldErrors.value[`variants.${index}.${field}`];
}

function splitList(value: string): string[] {
  return value
    .split(',')
    .map((item) => item.trim())
    .filter((item) => item !== '');
}

const parsedTags = computed(() => splitList(form.tagsText));

const KNOWN_FIELDS = new Set([
  'name', 'slug', 'category_id', 'description', 'material', 'care_instructions',
  'tags', 'status', 'weight_gram',
  'variants', 'meta',
]);

function isKnownField(key: string): boolean {
  return KNOWN_FIELDS.has(key) || key.startsWith('variants.') || key.startsWith('meta.');
}

function tabForKey(key: string): string {
  if (key.startsWith('variants')) return 'varian';
  if (key.startsWith('meta')) return 'seo';
  if (key === 'weight_gram' || key.startsWith('bulk_')) return 'harga';
  return 'info';
}

function validate(): boolean {
  const errors: Record<string, string> = {};

  if (String(form.name).trim() === '') errors.name = 'Nama produk wajib diisi.';
  if (form.category_id === '') errors.category_id = 'Kategori wajib dipilih.';
  if (String(form.description).trim() === '') errors.description = 'Deskripsi wajib diisi.';

  const weight = Number(form.weight_gram);
  if (String(form.weight_gram).trim() === '' || !Number.isFinite(weight) || weight < 0) {
    errors.weight_gram = 'Berat wajib diisi, minimal 0 gram.';
  }

  if (variants.value.length === 0) {
    // Mode tanpa varian: cukup isi harga & stok di tab Harga & Berat —
    // varian tunggal 'Default/All' dibuat otomatis saat menyimpan.
    const bulkPrice = Number(bulk.price);
    if (String(bulk.price).trim() === '' || !Number.isFinite(bulkPrice) || bulkPrice <= 0) {
      errors.bulk_price = 'Harga dasar wajib diisi lebih dari 0.';
    }
    const bulkStock = Number(bulk.stock);
    if (String(bulk.stock).trim() === '' || !Number.isFinite(bulkStock) || bulkStock < 0) {
      errors.bulk_stock = 'Stok wajib diisi, minimal 0.';
    }
  }
  const skuSeen = new Map<string, number>();
  variants.value.forEach((variant, index) => {
    const prefix = `variants.${index}`;
    const sku = String(variant.sku).trim();
    if (sku === '') {
      errors[`${prefix}.sku`] = 'SKU wajib diisi.';
    } else {
      const lower = sku.toLowerCase();
      const firstIndex = skuSeen.get(lower);
      if (firstIndex !== undefined) {
        errors[`${prefix}.sku`] = `SKU duplikat dengan baris ${firstIndex + 1}.`;
      } else {
        skuSeen.set(lower, index);
      }
    }
    if (String(variant.color).trim() === '') errors[`${prefix}.color`] = 'Bentuk wajib diisi.';
    if (String(variant.size).trim() === '') errors[`${prefix}.size`] = 'Kemasan wajib diisi.';

    const price = Number(variant.price);
    if (String(variant.price).trim() === '' || !Number.isFinite(price) || price <= 0) {
      errors[`${prefix}.price`] = 'Harga wajib diisi lebih dari 0.';
    }
    if (String(variant.sale_price).trim() !== '') {
      const salePrice = Number(variant.sale_price);
      if (!Number.isFinite(salePrice) || salePrice <= 0) {
        errors[`${prefix}.sale_price`] = 'Harga promo tidak valid.';
      }
    }

    const starts = variant.sale_starts_at;
    const ends = variant.sale_ends_at;
    if (starts && !ends) {
      errors[`${prefix}.sale_ends_at`] = 'Tanggal selesai promo wajib diisi.';
    } else if (!starts && ends) {
      errors[`${prefix}.sale_starts_at`] = 'Tanggal mulai promo wajib diisi.';
    } else if (starts && ends && starts >= ends) {
      errors[`${prefix}.sale_ends_at`] = 'Tanggal selesai harus setelah tanggal mulai.';
    }

    const stock = Number(variant.stock);
    if (String(variant.stock).trim() === '' || !Number.isFinite(stock) || stock < 0) {
      errors[`${prefix}.stock`] = 'Stok wajib diisi, minimal 0.';
    }
  });

  fieldErrors.value = errors;
  const firstKey = Object.keys(errors)[0];
  if (firstKey !== undefined) {
    activeTab.value = tabForKey(firstKey);
    return false;
  }
  return true;
}

function buildPayload(): ProductInput {
  const payload: ProductInput = {
    name: String(form.name).trim(),
    category_id: Number(form.category_id),
    description: String(form.description).trim(),
    material: form.material.trim(),
    care_instructions: form.care_instructions.trim(),
    // Masih wajib divalidasi backend (AdminProductController) — tidak diedit di form.
    gender: 'unisex',
    age_min_months: 0,
    age_max_months: 144,
    tags: parsedTags.value,
    status: form.status as ProductStatus,
    weight_gram: Number(form.weight_gram),
    variants: variants.value.map((variant) => ({
      sku: String(variant.sku).trim(),
      color: String(variant.color).trim(),
      size: String(variant.size).trim(),
      price: Number(variant.price),
      sale_price: String(variant.sale_price).trim() === '' ? null : Number(variant.sale_price),
      sale_starts_at: localInputToApi(variant.sale_starts_at),
      sale_ends_at: localInputToApi(variant.sale_ends_at),
      stock: Number(variant.stock),
      weight_gram: String(variant.weight_gram).trim() === '' ? null : Number(variant.weight_gram),
    })),
  };

  // Produk tanpa varian: buat satu varian 'Default/All' otomatis dari tab
  // Harga & Berat — admin cukup isi harga + stok (+ berat) di satu tempat.
  if (payload.variants.length === 0) {
    payload.variants.push({
      sku: `AUTO-${Date.now().toString(36).toUpperCase()}`,
      color: 'Default',
      size: 'All',
      price: Number(bulk.price),
      sale_price: String(bulk.sale_price).trim() === '' ? null : Number(bulk.sale_price),
      sale_starts_at: localInputToApi(bulk.sale_starts_at),
      sale_ends_at: localInputToApi(bulk.sale_ends_at),
      stock: Number(bulk.stock),
      weight_gram: String(form.weight_gram).trim() === '' ? null : Number(form.weight_gram),
    });
  }
  const slug = form.slug.trim();
  if (slug !== '') payload.slug = slug;
  // meta SEO di luar contract (PRD §9.9; kolom products.meta = jsonb per PRD §11).
  if (form.seo_title.trim() !== '' || form.seo_description.trim() !== '') {
    payload.meta = {
      seo_title: form.seo_title.trim(),
      seo_description: form.seo_description.trim(),
    };
  }
  return payload;
}

/* ---------- Simpan / hapus ---------- */

const saving = ref(false);
const deleting = ref(false);

function handleSaveError(error: unknown) {
  if (!(error instanceof ApiError)) {
    toast.push('Terjadi kesalahan tak terduga. Coba lagi.', 'error');
    return;
  }
  const inline: Record<string, string> = {};
  const unknown: string[] = [];
  for (const [key, message] of Object.entries(error.fieldErrors)) {
    if (isKnownField(key)) inline[key] = message;
    else unknown.push(message);
  }
  fieldErrors.value = inline;
  saveBanner.value = unknown.length > 0 ? unknown.join(' · ') : '';
  if (unknown.length > 0) toast.push(error.message, 'error');
  const firstKey = Object.keys(inline)[0];
  if (firstKey !== undefined) activeTab.value = tabForKey(firstKey);
}

async function save() {
  fieldErrors.value = {};
  saveBanner.value = '';
  if (!validate()) {
    toast.push('Periksa kembali isian yang belum valid.', 'error');
    return;
  }
  saving.value = true;
  try {
    const payload = buildPayload();
    if (isEdit.value) {
      await apiPut<AdminProductDetail>(`/admin/products/${detailId.value}`, payload);
      toast.push('Produk disimpan', 'success');
    } else {
      const { data } = await apiPost<AdminProductDetail>('/admin/products', payload);
      toast.push('Produk disimpan', 'success');
      activeTab.value = 'gambar';
      await router.replace(`/produk/${data.edit_key}`);
    }
  } catch (error) {
    handleSaveError(error);
  } finally {
    saving.value = false;
  }
}

async function removeProduct() {
  if (!isEdit.value) return;
  const approved = await confirm.ask({
    title: 'Hapus produk?',
    message: `Produk "${form.name}" akan dihapus permanen.`,
    danger: true,
    confirmText: 'Hapus',
  });
  if (!approved) return;
  deleting.value = true;
  try {
    await apiDelete(`/admin/products/${detailId.value}`);
    toast.push('Produk dihapus', 'success');
    await router.push('/produk');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus produk.', 'error');
  } finally {
    deleting.value = false;
  }
}

/* ---------- Varian: baris manual & generator ---------- */

function addVariant() {
  variants.value.push({
    key: ++rowKey,
    sku: '',
    color: '',
    size: '',
    price: '',
    sale_price: '',
    sale_starts_at: '',
    sale_ends_at: '',
    stock: '0',
    weight_gram: '',
  });
}

function removeVariant(index: number) {
  variants.value.splice(index, 1);
}

const genColors = ref('');
const genSizes = ref('');

/** Kombinasi bentuk×kemasan yang belum ada; SKU unik otomatis (mis. CBM-STL1-KTL-250GR). */
function generateVariants() {
  const colors = splitList(genColors.value);
  const sizes = splitList(genSizes.value);
  if (colors.length === 0 || sizes.length === 0) {
    toast.push('Isi daftar bentuk dan kemasan (pisahkan dengan koma).', 'error');
    return;
  }
  const combos = new Set(
    variants.value.map((v) => `${v.color.trim().toLowerCase()}|${v.size.trim().toLowerCase()}`),
  );
  const usedSkus = new Set(variants.value.map((v) => v.sku.trim().toLowerCase()));
  let added = 0;
  for (const color of colors) {
    for (const size of sizes) {
      const combo = `${color.toLowerCase()}|${size.toLowerCase()}`;
      if (combos.has(combo)) continue;
      combos.add(combo);
      const base = `CBM-${color.toLowerCase().replace(/\s+/g, '-')}-${size.toLowerCase().replace(/\s+/g, '-')}`;
      let sku = base;
      let suffix = 2;
      while (usedSkus.has(sku.toLowerCase())) {
        sku = `${base}-${suffix}`;
        suffix += 1;
      }
      usedSkus.add(sku.toLowerCase());
      variants.value.push({
        key: ++rowKey,
        sku,
        color,
        size,
        price: '',
        sale_price: '',
        sale_starts_at: '',
        sale_ends_at: '',
        stock: '0',
        weight_gram: '',
      });
      added += 1;
    }
  }
  if (added > 0) toast.push(`${added} varian ditambahkan.`, 'success');
  else toast.push('Semua kombinasi sudah ada di tabel.', 'info');
}

/* ---------- Harga & promo massal ---------- */

const bulk = reactive({
  price: '',
  sale_price: '',
  sale_starts_at: '',
  sale_ends_at: '',
  /** Stok utk varian otomatis saat produk tanpa varian. */
  stock: '',
});
const bulkErrors = ref<Record<string, string>>({});

function applyBulk() {
  bulkErrors.value = {};
  const errors: Record<string, string> = {};
  const price = Number(bulk.price);
  if (String(bulk.price).trim() === '' || !Number.isFinite(price) || price <= 0) {
    errors.price = 'Harga dasar wajib diisi lebih dari 0.';
  }
  if (String(bulk.sale_price).trim() !== '') {
    const salePrice = Number(bulk.sale_price);
    if (!Number.isFinite(salePrice) || salePrice <= 0) {
      errors.sale_price = 'Harga promo tidak valid.';
    }
  }
  if (bulk.sale_starts_at && !bulk.sale_ends_at) {
    errors.sale_ends_at = 'Tanggal selesai promo wajib diisi.';
  } else if (!bulk.sale_starts_at && bulk.sale_ends_at) {
    errors.sale_starts_at = 'Tanggal mulai promo wajib diisi.';
  } else if (bulk.sale_starts_at && bulk.sale_ends_at && bulk.sale_starts_at >= bulk.sale_ends_at) {
    errors.sale_ends_at = 'Tanggal selesai harus setelah tanggal mulai.';
  }
  if (Object.keys(errors).length > 0) {
    bulkErrors.value = errors;
    return;
  }
  for (const variant of variants.value) {
    variant.price = String(price);
    variant.sale_price = String(bulk.sale_price).trim() === '' ? '' : String(Number(bulk.sale_price));
    variant.sale_starts_at = bulk.sale_starts_at;
    variant.sale_ends_at = bulk.sale_ends_at;
  }
  toast.push(`Harga diterapkan ke ${variants.value.length} varian.`, 'success');
}

const priceSummary = computed(() => {
  const prices = variants.value
    .map((variant) => Number(variant.price))
    .filter((price) => Number.isFinite(price) && price > 0);
  return {
    count: variants.value.length,
    min: prices.length > 0 ? Math.min(...prices) : null,
    max: prices.length > 0 ? Math.max(...prices) : null,
  };
});

/* ---------- Gambar ---------- */

const uploading = ref(false);
const uploadFile = ref<File | null>(null);
const uploadAlt = ref('');
const fileInput = ref<HTMLInputElement | null>(null);
const busyImageId = ref<number | null>(null);

function onFileChange(event: Event) {
  const input = event.target as HTMLInputElement;
  uploadFile.value = input.files?.[0] ?? null;
}

async function uploadImage() {
  const file = uploadFile.value;
  if (!file) {
    toast.push('Pilih file gambar terlebih dahulu.', 'error');
    return;
  }
  uploading.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('alt', uploadAlt.value.trim());
    const { data } = await apiUpload<Omit<AdminProductImage, 'alt'>>(
      `/admin/products/${detailId.value}/images`,
      formData,
    );
    const image: AdminProductImage = { ...data, alt: uploadAlt.value.trim() || null };
    images.value = [...images.value, image].sort((a, b) => a.sort_order - b.sort_order);
    uploadFile.value = null;
    uploadAlt.value = '';
    if (fileInput.value) fileInput.value.value = '';
    toast.push('Gambar diunggah', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal mengunggah gambar.', 'error');
  } finally {
    uploading.value = false;
  }
}

/** Sinkronkan daftar gambar dari server tanpa menyentuh isi form. */
async function reloadImages() {
  try {
    const { data } = await apiGet<AdminProductDetail>(`/admin/products/${productId.value}`);
    images.value = [...(data.images ?? [])].sort((a, b) => a.sort_order - b.sort_order);
  } catch {
    toast.push('Gagal memuat ulang daftar gambar.', 'error');
  }
}

async function saveImageAlt(image: AdminProductImage) {
  busyImageId.value = image.id;
  try {
    await apiPatch<{ id: number }>(`/admin/images/${image.id}`, {
      alt: image.alt ?? '',
      sort_order: image.sort_order,
    });
    toast.push('Teks alt disimpan', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menyimpan teks alt.', 'error');
  } finally {
    busyImageId.value = null;
  }
}

async function moveImage(index: number, direction: -1 | 1) {
  const target = index + direction;
  const list = images.value;
  if (target < 0 || target >= list.length) return;
  const current = list[index];
  const other = list[target];
  busyImageId.value = current.id;
  try {
    // Tukar sort_order kedua gambar, lalu PATCH keduanya.
    await apiPatch<{ id: number }>(`/admin/images/${current.id}`, {
      sort_order: other.sort_order,
      alt: current.alt ?? '',
    });
    await apiPatch<{ id: number }>(`/admin/images/${other.id}`, {
      sort_order: current.sort_order,
      alt: other.alt ?? '',
    });
    const order = current.sort_order;
    current.sort_order = other.sort_order;
    other.sort_order = order;
    list.splice(index, 1, other);
    list.splice(target, 1, current);
    toast.push('Urutan gambar diperbarui', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal mengubah urutan gambar.', 'error');
    void reloadImages();
  } finally {
    busyImageId.value = null;
  }
}

function onAltInput(image: AdminProductImage, event: Event) {
  image.alt = (event.target as HTMLInputElement).value;
}

// DEVIASI contract: contract hanya menyebut PATCH /admin/images/{id} "{sort_order, alt} / hapus";
// "hapus" diwujudkan sebagai DELETE /admin/images/{id}.
async function deleteImage(image: AdminProductImage) {
  const approved = await confirm.ask({
    title: 'Hapus gambar?',
    message: 'Gambar akan dihapus dari produk ini.',
    danger: true,
    confirmText: 'Hapus',
  });
  if (!approved) return;
  busyImageId.value = image.id;
  try {
    await apiDelete(`/admin/images/${image.id}`);
    images.value = images.value.filter((item) => item.id !== image.id);
    toast.push('Gambar dihapus', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus gambar.', 'error');
  } finally {
    busyImageId.value = null;
  }
}
</script>

<template>
  <div>
    <PageHeader :title="pageTitle" :subtitle="isEdit ? form.name : undefined">
      <template #actions>
        <button type="button" class="btn btn-outline" :disabled="saving" @click="router.back()">
          Batal
        </button>
        <button
          v-if="isEdit && allowDelete"
          type="button"
          class="btn btn-danger"
          :disabled="saving || deleting"
          @click="removeProduct"
        >
          <AppIcon v-if="deleting" name="refresh" :size="16" class="animate-spin" />
          Hapus Produk
        </button>
        <button type="button" class="btn btn-primary" :disabled="loading || saving" @click="save">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': saving }" />
          {{ saving ? 'Menyimpan…' : 'Simpan' }}
        </button>
      </template>
    </PageHeader>

    <div
      v-if="saveBanner"
      class="mb-4 flex items-start gap-2 rounded-lg border border-warn/40 bg-warn/10 px-4 py-3 text-sm text-ink"
    >
      <AppIcon name="alert" :size="18" class="mt-0.5 shrink-0 text-warn" />
      <p>{{ saveBanner }}</p>
    </div>

    <div v-if="loadError && !loading" class="card flex flex-col items-center gap-3 p-8 text-center">
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="loadAll">Coba lagi</button>
    </div>

    <div v-else-if="loading" class="card" aria-busy="true">
      <SkeletonRows :rows="8" :cols="4" />
    </div>

    <div v-else class="card p-5">
      <UiTabs v-model="activeTab" :tabs="tabs" />

      <div class="mt-5">
        <!-- Info Dasar -->
        <div v-show="activeTab === 'info'" class="grid gap-4 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <FormField label="Nama Produk" required :error="err('name')">
              <input
                v-model="form.name"
                type="text"
                class="input"
                :class="{ 'input-err': err('name') }"
                placeholder="cth: Saus Tomat Botol"
              />
            </FormField>
          </div>
          <FormField label="Slug" :error="err('slug')" hint="kosongkan untuk otomatis">
            <input v-model="form.slug" type="text" class="input" placeholder="otomatis dari nama" />
          </FormField>
          <FormField label="Kategori" required :error="err('category_id')">
            <select
              v-model="form.category_id"
              class="select"
              :class="{ 'input-err': err('category_id') }"
            >
              <option value="" disabled>Pilih kategori</option>
              <option
                v-for="option in categoryOptions"
                :key="option.id"
                :value="String(option.id)"
                :style="{ paddingLeft: `${12 + option.depth * 16}px` }"
              >
                {{ option.label }}
              </option>
            </select>
          </FormField>
          <div class="sm:col-span-2">
            <FormField label="Deskripsi" required :error="err('description')">
              <textarea
                v-model="form.description"
                class="textarea"
                :class="{ 'input-err': err('description') }"
                rows="4"
                placeholder="Deskripsi produk untuk halaman toko"
              ></textarea>
            </FormField>
          </div>
          <FormField label="Komposisi" :error="err('material')">
            <input v-model="form.material" type="text" class="input" placeholder="cth: cabe merah, bawang putih, garam" />
          </FormField>
          <FormField label="Penyimpanan" :error="err('care_instructions')">
            <input v-model="form.care_instructions" type="text" class="input" placeholder="cth: Simpan di kulkas setelah dibuka, habiskan 14 hari" />
          </FormField>
          <FormField label="Status" :error="err('status')">
            <select v-model="form.status" class="select">
              <option v-for="option in statusOptions" :key="option.key" :value="option.key">
                {{ option.label }}
              </option>
            </select>
          </FormField>
          <div class="sm:col-span-2">
            <FormField label="Tags" :error="err('tags')" hint="Pisahkan dengan koma">
              <input
                v-model="form.tagsText"
                type="text"
                class="input"
                placeholder="cth: saus, minyak, dapur"
              />
            </FormField>
            <div v-if="parsedTags.length > 0" class="mt-2 flex flex-wrap gap-2">
              <span v-for="tag in parsedTags" :key="tag" class="chip chip-on">{{ tag }}</span>
            </div>
          </div>
        </div>

        <!-- Gambar -->
        <div v-show="activeTab === 'gambar'">
          <EmptyState
            v-if="!isEdit"
            icon="photo"
            title="Simpan produk dulu untuk mengunggah gambar"
            message="Gambar produk dikelola setelah produk tersimpan."
          />
          <template v-else>
            <div class="rounded-lg border border-line bg-paper p-4">
              <p class="label">Unggah Gambar</p>
              <div class="flex flex-wrap items-end gap-3">
                <input
                  ref="fileInput"
                  type="file"
                  accept="image/*"
                  class="text-sm text-muted"
                  @change="onFileChange"
                />
                <input
                  v-model="uploadAlt"
                  type="text"
                  class="input w-64"
                  placeholder="Teks alt (opsional)"
                />
                <button
                  type="button"
                  class="btn btn-primary"
                  :disabled="!uploadFile || uploading"
                  @click="uploadImage"
                >
                  <AppIcon name="upload" :size="16" :class="{ 'animate-spin': uploading }" />
                  Unggah
                </button>
              </div>
            </div>

            <div
              v-if="images.length > 0"
              class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
              <div v-for="(image, index) in images" :key="image.id" class="rounded-lg border border-line p-3">
                <img
                  :src="assetUrl(image.url)"
                  :alt="image.alt ?? ''"
                  class="aspect-[3/4] w-full rounded-lg bg-paper object-cover"
                />
                <div class="mt-3">
                  <FormField label="Teks alt">
                    <input
                      :value="image.alt ?? ''"
                      type="text"
                      class="input"
                      placeholder="Deskripsi gambar"
                      @input="onAltInput(image, $event)"
                    />
                  </FormField>
                </div>
                <div class="mt-2 flex items-center gap-1">
                  <button
                    type="button"
                    class="btn btn-ghost btn-sm"
                    title="Naik"
                    :disabled="index === 0 || busyImageId !== null"
                    @click="moveImage(index, -1)"
                  >
                    <AppIcon name="chevron-up" :size="16" />
                  </button>
                  <button
                    type="button"
                    class="btn btn-ghost btn-sm"
                    title="Turun"
                    :disabled="index === images.length - 1 || busyImageId !== null"
                    @click="moveImage(index, 1)"
                  >
                    <AppIcon name="chevron-down" :size="16" />
                  </button>
                  <span class="flex-1"></span>
                  <button
                    type="button"
                    class="btn btn-outline btn-sm"
                    :disabled="busyImageId !== null"
                    @click="saveImageAlt(image)"
                  >
                    <AppIcon name="check" :size="14" />
                    Simpan Alt
                  </button>
                  <button
                    type="button"
                    class="btn btn-ghost btn-sm text-bad"
                    :disabled="busyImageId !== null"
                    @click="deleteImage(image)"
                  >
                    <AppIcon name="trash" :size="14" />
                    Hapus
                  </button>
                </div>
              </div>
            </div>
            <EmptyState
              v-else
              icon="photo"
              title="Belum ada gambar"
              message="Unggah gambar produk menggunakan formulir di atas."
            />
          </template>
        </div>

        <!-- Varian -->
        <div v-show="activeTab === 'varian'">
          <div class="rounded-lg border border-line bg-paper p-4">
            <p class="label">Generator Massal (Bentuk × Kemasan)</p>
            <div class="flex flex-wrap items-end gap-3">
              <div class="w-56">
                <FormField label="Daftar bentuk">
                  <input v-model="genColors" type="text" class="input" placeholder="Cair, Kental, Basah, Bubuk" />
                </FormField>
              </div>
              <div class="w-56">
                <FormField label="Daftar kemasan">
                  <input v-model="genSizes" type="text" class="input" placeholder="250 ml, 500 ml, 1 L" />
                </FormField>
              </div>
              <button type="button" class="btn btn-outline" @click="generateVariants">
                <AppIcon name="plus" :size="16" />
                Generate
              </button>
              <button type="button" class="btn btn-outline" @click="addVariant">
                <AppIcon name="plus" :size="16" />
                Tambah Varian
              </button>
            </div>
          </div>

          <div class="table-wrap mt-4">
            <table class="table min-w-[1200px]">
              <thead>
                <tr>
                  <th class="th">SKU</th>
                  <th class="th">Bentuk</th>
                  <th class="th">Kemasan</th>
                  <th class="th">Harga</th>
                  <th class="th">Harga Promo</th>
                  <th class="th">Mulai Promo</th>
                  <th class="th">Selesai Promo</th>
                  <th class="th">Stok</th>
                  <th class="th">Berat (g)</th>
                  <th class="th">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(variant, index) in variants" :key="variant.key">
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'sku')">
                      <input
                        v-model="variant.sku"
                        type="text"
                        class="input w-36"
                        :class="{ 'input-err': variantError(index, 'sku') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'color')">
                      <input
                        v-model="variant.color"
                        type="text"
                        class="input w-28"
                        :class="{ 'input-err': variantError(index, 'color') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'size')">
                      <input
                        v-model="variant.size"
                        type="text"
                        class="input w-24"
                        :class="{ 'input-err': variantError(index, 'size') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'price')">
                      <input
                        v-model="variant.price"
                        type="number"
                        min="0"
                        class="input w-32"
                        :class="{ 'input-err': variantError(index, 'price') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'sale_price')">
                      <input
                        v-model="variant.sale_price"
                        type="number"
                        min="0"
                        class="input w-32"
                        :class="{ 'input-err': variantError(index, 'sale_price') }"
                        placeholder="-"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'sale_starts_at')">
                      <input
                        v-model="variant.sale_starts_at"
                        type="datetime-local"
                        class="input w-48"
                        :class="{ 'input-err': variantError(index, 'sale_starts_at') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'sale_ends_at')">
                      <input
                        v-model="variant.sale_ends_at"
                        type="datetime-local"
                        class="input w-48"
                        :class="{ 'input-err': variantError(index, 'sale_ends_at') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'stock')">
                      <input
                        v-model="variant.stock"
                        type="number"
                        min="0"
                        class="input w-24"
                        :class="{ 'input-err': variantError(index, 'stock') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <FormField label="" :error="variantError(index, 'weight_gram')">
                      <input
                        v-model="variant.weight_gram"
                        type="number"
                        min="0"
                        placeholder="ikut produk"
                        class="input w-24"
                        :class="{ 'input-err': variantError(index, 'weight_gram') }"
                      />
                    </FormField>
                  </td>
                  <td class="td">
                    <button
                      type="button"
                      class="btn btn-ghost btn-sm text-bad"
                      title="Hapus varian"
                      @click="removeVariant(index)"
                    >
                      <AppIcon name="trash" :size="16" />
                    </button>
                  </td>
                </tr>
                <tr v-if="variants.length === 0">
                  <td class="td" colspan="10">
                    <p class="py-4 text-center text-sm text-muted">
                      Belum ada varian. Tambah manual atau gunakan generator massal di atas.
                    </p>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-if="err('variants')" class="field-err">{{ err('variants') }}</p>
        </div>

        <!-- Harga & Promo -->
        <div v-show="activeTab === 'harga'" class="grid gap-4 sm:grid-cols-2">
          <FormField label="Harga Dasar" required :error="bulkErrors.price">
            <input
              v-model="bulk.price"
              type="number"
              min="0"
              class="input"
              :class="{ 'input-err': bulkErrors.price }"
              placeholder="cth: 120000"
            />
          </FormField>
          <FormField label="Harga Promo (opsional)" :error="bulkErrors.sale_price">
            <input
              v-model="bulk.sale_price"
              type="number"
              min="0"
              class="input"
              :class="{ 'input-err': bulkErrors.sale_price }"
              placeholder="kosongkan jika tanpa promo"
            />
          </FormField>
          <FormField label="Mulai Promo" :error="bulkErrors.sale_starts_at">
            <input
              v-model="bulk.sale_starts_at"
              type="datetime-local"
              class="input"
              :class="{ 'input-err': bulkErrors.sale_starts_at }"
            />
          </FormField>
          <FormField label="Selesai Promo" :error="bulkErrors.sale_ends_at">
            <input
              v-model="bulk.sale_ends_at"
              type="datetime-local"
              class="input"
              :class="{ 'input-err': bulkErrors.sale_ends_at }"
            />
          </FormField>
          <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
            <button
              type="button"
              class="btn btn-outline"
              :disabled="variants.length === 0"
              @click="applyBulk"
            >
              Terapkan ke Semua Varian
            </button>
          </div>
          <div class="rounded-lg border border-line bg-paper p-4 sm:col-span-2">
            <p class="section-title">Ringkasan</p>
            <div class="mt-2 flex flex-wrap gap-x-8 gap-y-2 text-sm">
              <p>
                <span class="text-muted">Jumlah varian:</span>
                <span class="ml-1 font-semibold text-ink">{{ priceSummary.count }}</span>
              </p>
              <p>
                <span class="text-muted">Harga termurah:</span>
                <span class="ml-1 font-semibold text-ink">
                  {{ priceSummary.min === null ? '—' : formatRupiah(priceSummary.min) }}
                </span>
              </p>
              <p>
                <span class="text-muted">Harga tertinggi:</span>
                <span class="ml-1 font-semibold text-ink">
                  {{ priceSummary.max === null ? '—' : formatRupiah(priceSummary.max) }}
                </span>
              </p>
            </div>
          </div>
          <!-- Berat: dipindah dari tab Pengiriman — berat utama kini per varian
               (tab Varian); di sini berat produk utk varian tanpa berat & mode
               tanpa varian. -->
          <FormField label="Berat Produk (gram)" required :error="err('weight_gram')" hint="untuk hitung ongkir — bila varian tidak mengisi berat sendiri">
            <input
              v-model="form.weight_gram"
              type="number"
              min="0"
              class="input w-48"
              :class="{ 'input-err': err('weight_gram') }"
            />
          </FormField>
          <FormField
            v-if="variants.length === 0"
            label="Stok"
            required
            :error="err('bulk_stock')"
            hint="Produk belum punya varian — stok ini dipakai varian 'Default/All' yang dibuat otomatis saat simpan."
          >
            <input
              v-model="bulk.stock"
              type="number"
              min="0"
              class="input w-48"
              :class="{ 'input-err': err('bulk_stock') }"
            />
          </FormField>
        </div>

        <!-- SEO -->
        <div v-show="activeTab === 'seo'" class="grid gap-4 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <FormField label="SEO Title" :error="err('meta.seo_title')" hint="Maksimal 70 karakter">
              <div class="flex items-center gap-3">
                <input
                  v-model="form.seo_title"
                  type="text"
                  maxlength="70"
                  class="input"
                  :class="{ 'input-err': err('meta.seo_title') }"
                />
                <span class="shrink-0 text-xs text-muted">{{ form.seo_title.length }}/70</span>
              </div>
            </FormField>
          </div>
          <div class="sm:col-span-2">
            <FormField
              label="SEO Description"
              :error="err('meta.seo_description')"
              hint="Maksimal 160 karakter"
            >
              <div class="flex items-start gap-3">
                <textarea
                  v-model="form.seo_description"
                  maxlength="160"
                  rows="3"
                  class="textarea"
                  :class="{ 'input-err': err('meta.seo_description') }"
                ></textarea>
                <span class="shrink-0 text-xs text-muted">{{ form.seo_description.length }}/160</span>
              </div>
            </FormField>
          </div>
        </div>

        <!-- Pengiriman: tab dihapus — berat kini per varian (tab Varian)
             dan berat produk di tab Harga & Berat. -->
      </div>
    </div>
  </div>
</template>
