<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';

import type { CategoryInput } from '@/api/admin-types';
import type { Category } from '@cbm/shared';
import { ApiError, apiDelete, apiGet, apiPost, apiPut, apiUpload } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';

const toast = useToastStore();
const confirm = useConfirmStore();

/**
 * Key ikon contract (docs/api/contract.md → Category.icon).
 * Wajib identik dengan validasi backend (in:ulekan,cabai,rempah,botol,
 * sachet,bubuk,paket).
 */
const ICON_KEYS = ['ulekan', 'cabai', 'rempah', 'botol', 'sachet', 'bubuk', 'paket'] as const;
const DEFAULT_COLOR = '#F5C542';

/** Baris pohon: kategori + posisinya (tingkat, index dalam grup saudara). */
interface FlatNode {
  category: Category;
  depth: number;
  index: number;
  siblings: Category[];
}

const categories = ref<Category[]>([]);
const loading = ref(true);
const saving = ref(false);
/** Id kategori yang sedang diproses (toggle/urutan/hapus) — kunci tombol lain. */
const busyId = ref<number | null>(null);

/**
 * Contract menyebut GET /admin/categories berbentuk pohon. Normalisasi ini
 * menerima baik respons nested (children) maupun flat list (parent_id saja)
 * dan selalu menghasilkan root + children terurut.
 */
function normalizeTree(list: Category[]): Category[] {
  const flat: Category[] = [];
  const walk = (items: Category[]) => {
    for (const item of items) {
      flat.push(item);
      if (item.children?.length) walk(item.children);
    }
  };
  walk(list);

  const byId = new Map<number, Category>();
  for (const item of flat) byId.set(item.id, { ...item, children: [] });

  const roots: Category[] = [];
  for (const item of flat) {
    const node = byId.get(item.id);
    if (!node) continue;
    const parent = item.parent_id === null ? undefined : byId.get(item.parent_id);
    if (parent?.children) parent.children.push(node);
    else roots.push(node);
  }
  return roots;
}

function sorted(list: Category[]): Category[] {
  return [...list].sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
}

/** Pohon → daftar rata untuk render; grup saudara ikut tersimpan untuk aksi urutan. */
function flattenNodes(list: Category[], depth: number, out: FlatNode[]): void {
  list.forEach((category, index) => {
    out.push({ category, depth, index, siblings: list });
    const children = sorted(category.children ?? []);
    if (children.length) flattenNodes(children, depth + 1, out);
  });
}

const nodes = computed<FlatNode[]>(() => {
  const out: FlatNode[] = [];
  flattenNodes(sorted(normalizeTree(categories.value)), 0, out);
  return out;
});

/** Induk yang boleh dipilih hanya root (kedalaman maksimal 2). */
const rootOptions = computed(() => nodes.value.filter((node) => node.depth === 0));

interface FormState {
  id: number | null;
  parent_id: string;
  name: string;
  slug: string;
  icon: string;
  icon_image: string;
  color: string;
  sort_order: string;
  is_active: boolean;
  is_featured: boolean;
}

const modalOpen = ref(false);
const savingForm = ref(false);
const fieldErrors = ref<Record<string, string>>({});
const parentOptions = ref<Category[]>([]);
/** Kategori yang sudah punya anak harus tetap di root agar kedalaman ≤ 2. */
const parentLocked = ref(false);
const form = reactive<FormState>({
  id: null,
  parent_id: '',
  name: '',
  slug: '',
  icon: ICON_KEYS[0],
  icon_image: '',
  color: DEFAULT_COLOR,
  sort_order: '1',
  is_active: true,
  is_featured: false,
});

function nextSortOrder(parentId: number | null): number {
  const siblings = nodes.value.filter((node) => node.category.parent_id === parentId);
  return siblings.reduce((max, node) => Math.max(max, node.category.sort_order), 0) + 1;
}

function openCreate(parent: Category | null) {
  form.id = null;
  form.icon_image = '';
  form.parent_id = parent ? String(parent.id) : '';
  form.name = '';
  form.slug = '';
  form.icon = ICON_KEYS[0];
  form.color = DEFAULT_COLOR;
  form.sort_order = String(nextSortOrder(parent ? parent.id : null));
  form.is_active = true;
  form.is_featured = false;
  parentOptions.value = rootOptions.value.map((node) => node.category);
  parentLocked.value = false;
  fieldErrors.value = {};
  modalOpen.value = true;
}

/* ---------- Gambar ikon kategori (opsional; mengalahkan ikon vektor) ---------- */
const uploadingIcon = ref(false);

async function pickIconFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file || !form.id) return;
  uploadingIcon.value = true;
  try {
    const data = new FormData();
    data.append('file', file);
    const res = await apiUpload<{ icon_image: string }>(`/admin/categories/${form.id}/icon-image`, data);
    if (res.data?.icon_image) {
      form.icon_image = res.data.icon_image;
      toast.push('Gambar ikon diunggah.', 'success');
    }
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal mengunggah gambar ikon.', 'error');
  } finally {
    uploadingIcon.value = false;
  }
}

async function removeIconFile(): Promise<void> {
  if (!form.id) return;
  try {
    await apiDelete(`/admin/categories/${form.id}/icon-image`);
    form.icon_image = '';
    toast.push('Gambar ikon dihapus — kembali ke ikon vektor.', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus gambar ikon.', 'error');
  }
}

function openEdit(node: FlatNode) {
  const category = node.category;
  form.id = category.id;
  form.parent_id = category.parent_id === null ? '' : String(category.parent_id);
  form.name = category.name;
  form.slug = category.slug;
  form.icon = category.icon;
  form.icon_image = category.icon_image ?? '';
  form.color = category.color || DEFAULT_COLOR;
  form.sort_order = String(category.sort_order);
  form.is_active = category.is_active;
  form.is_featured = category.is_featured ?? false;
  parentOptions.value = rootOptions.value
    .map((root) => root.category)
    .filter((root) => root.id !== category.id);
  parentLocked.value = (category.children ?? []).length > 0;
  fieldErrors.value = {};
  modalOpen.value = true;
}

/** Payload PUT lengkap dari data kategori yang sudah ada + penimpaan sebagian. */
function toInput(category: Category, overrides: Partial<CategoryInput> = {}): CategoryInput {
  return {
    parent_id: category.parent_id,
    name: category.name,
    slug: category.slug,
    icon: category.icon,
    color: category.color,
    sort_order: category.sort_order,
    is_active: category.is_active,
    is_featured: category.is_featured ?? false,
    ...overrides,
  };
}

async function load() {
  loading.value = true;
  try {
    const { data } = await apiGet<Category[]>('/admin/categories');
    categories.value = data;
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat kategori.', 'error');
  } finally {
    loading.value = false;
  }
}

async function submitForm() {
  fieldErrors.value = {};
  if (!form.name.trim()) {
    fieldErrors.value = { name: 'Nama kategori wajib diisi.' };
    return;
  }

  const payload: CategoryInput = {
    parent_id: form.parent_id ? Number(form.parent_id) : null,
    name: form.name.trim(),
    ...(form.slug.trim() ? { slug: form.slug.trim() } : {}),
    icon: form.icon,
    color: form.color,
    sort_order: Number(form.sort_order) || 0,
    is_active: form.is_active,
    is_featured: form.is_featured,
  };

  savingForm.value = true;
  try {
    if (form.id === null) {
      await apiPost<Category>('/admin/categories', payload);
      toast.push('Kategori ditambahkan', 'success');
    } else {
      await apiPut<Category>(`/admin/categories/${form.id}`, payload);
      toast.push('Kategori disimpan', 'success');
    }
    modalOpen.value = false;
    await load();
  } catch (error) {
    if (error instanceof ApiError && error.status === 422) {
      fieldErrors.value = error.fieldErrors;
    } else {
      toast.push(error instanceof ApiError ? error.message : 'Gagal menyimpan kategori.', 'error');
    }
  } finally {
    savingForm.value = false;
  }
}

async function toggleActive(node: FlatNode) {
  const category = node.category;
  busyId.value = category.id;
  try {
    await apiPut<Category>(
      `/admin/categories/${category.id}`,
      toInput(category, { is_active: !category.is_active }),
    );
    toast.push(
      category.is_active ? 'Kategori dinonaktifkan' : 'Kategori diaktifkan',
      'success',
    );
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal memperbarui kategori.', 'error');
  } finally {
    busyId.value = null;
  }
}

/** Tukar sort_order dengan saudara di sebelahnya: dua PUT lengkap lalu muat ulang. */
async function move(node: FlatNode, direction: -1 | 1) {
  const target = node.siblings[node.index + direction];
  if (!target) return;
  busyId.value = node.category.id;
  try {
    await apiPut<Category>(
      `/admin/categories/${node.category.id}`,
      toInput(node.category, { sort_order: target.sort_order }),
    );
    await apiPut<Category>(
      `/admin/categories/${target.id}`,
      toInput(target, { sort_order: node.category.sort_order }),
    );
    toast.push('Urutan kategori diperbarui', 'success');
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal memperbarui urutan.', 'error');
  } finally {
    busyId.value = null;
  }
}

async function remove(node: FlatNode) {
  const category = node.category;
  const approved = await confirm.ask({
    title: 'Hapus kategori',
    message: `Kategori ${category.name} akan dihapus.`,
    danger: true,
  });
  if (!approved) return;

  busyId.value = category.id;
  try {
    await apiDelete(`/admin/categories/${category.id}`);
    toast.push('Kategori dihapus', 'success');
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus kategori.', 'error');
  } finally {
    busyId.value = null;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader title="Kategori" subtitle="Pohon katalog: kategori utama dan anaknya (maksimal 2 tingkat)">
      <template #actions>
        <button type="button" class="btn btn-outline" :disabled="loading" @click="load">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
        <button type="button" class="btn btn-primary" @click="openCreate(null)">
          <AppIcon name="plus" :size="16" />
          Tambah kategori
        </button>
      </template>
    </PageHeader>

    <div class="card">
      <SkeletonRows v-if="loading" :rows="6" :cols="5" />

      <EmptyState v-else-if="nodes.length === 0" title="Belum ada kategori" icon="tag">
        <template #action>
          <button type="button" class="btn btn-primary" @click="openCreate(null)">
            <AppIcon name="plus" :size="16" />
            Tambah kategori
          </button>
        </template>
      </EmptyState>

      <ul v-else>
        <li
          v-for="item in nodes"
          :key="item.category.id"
          class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3 last:border-b-0"
          :class="item.depth > 0 ? 'border-l-2 pl-5' : ''"
          :style="item.depth > 0 ? { marginLeft: `${item.depth * 24}px` } : undefined"
        >
          <span
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold text-ink"
            :style="{ background: (item.category.color || DEFAULT_COLOR) + '22' }"
            aria-hidden="true"
          >
            {{ item.category.name.trim().charAt(0).toUpperCase() }}
          </span>

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="truncate text-sm font-semibold text-ink">
                {{ item.category.name }}
              </span>
              <button
                type="button"
                class="badge cursor-pointer transition hover:opacity-75"
                :class="
                  item.category.is_active
                    ? 'bg-ok/12 text-[#277a53]'
                    : 'border border-line bg-paper text-muted'
                "
                :disabled="busyId !== null"
                :title="
                  item.category.is_active ? 'Nonaktifkan kategori' : 'Aktifkan kategori'
                "
                @click="toggleActive(item)"
              >
                {{ item.category.is_active ? 'Aktif' : 'Nonaktif' }}
              </button>
              <span class="badge bg-teal/12 text-teal-dark">
                {{ item.category.product_count }} produk
              </span>
            </div>
            <p class="mt-0.5 truncate text-xs text-muted">{{ item.category.slug }}</p>
          </div>

          <div class="flex items-center gap-0.5">
            <button
              v-if="item.depth === 0"
              type="button"
              class="btn btn-ghost btn-sm"
              title="Tambah anak"
              aria-label="Tambah anak"
              :disabled="busyId !== null"
              @click="openCreate(item.category)"
            >
              <AppIcon name="plus" :size="15" />
            </button>
            <button
              type="button"
              class="btn btn-ghost btn-sm"
              title="Edit"
              aria-label="Edit kategori"
              :disabled="busyId !== null"
              @click="openEdit(item)"
            >
              <AppIcon name="pencil" :size="15" />
            </button>
            <button
              type="button"
              class="btn btn-ghost btn-sm"
              title="Naik"
              aria-label="Naikkan urutan"
              :disabled="busyId !== null || item.index === 0"
              @click="move(item, -1)"
            >
              <AppIcon name="chevron-up" :size="15" />
            </button>
            <button
              type="button"
              class="btn btn-ghost btn-sm"
              title="Turun"
              aria-label="Turunkan urutan"
              :disabled="busyId !== null || item.index === item.siblings.length - 1"
              @click="move(item, 1)"
            >
              <AppIcon name="chevron-down" :size="15" />
            </button>
            <button
              type="button"
              class="btn btn-ghost btn-sm text-bad"
              title="Hapus"
              aria-label="Hapus kategori"
              :disabled="busyId !== null"
              @click="remove(item)"
            >
              <AppIcon name="trash" :size="15" />
            </button>
          </div>
        </li>
      </ul>
    </div>

    <UiModal
      :open="modalOpen"
      :title="form.id === null ? 'Tambah kategori' : 'Edit kategori'"
      size="md"
      @close="modalOpen = false"
    >
      <form class="space-y-4" novalidate @submit.prevent="submitForm">
        <FormField label="Nama" required :error="fieldErrors.name">
          <input
            v-model="form.name"
            type="text"
            name="name"
            class="input"
            :class="{ 'input-err': fieldErrors.name }"
            placeholder="cth. Saus Tomat"
          />
        </FormField>

        <FormField label="Slug" :error="fieldErrors.slug" hint="Kosongkan untuk dibuat otomatis dari nama">
          <input
            v-model="form.slug"
            type="text"
            name="slug"
            class="input"
            :class="{ 'input-err': fieldErrors.slug }"
            placeholder="minyak"
          />
        </FormField>

        <FormField
          label="Induk"
          :error="fieldErrors.parent_id"
          :hint="parentLocked ? 'Kategori yang sudah punya anak harus tetap di root.' : ''"
        >
          <select
            v-model="form.parent_id"
            class="select"
            :class="{ 'input-err': fieldErrors.parent_id }"
            :disabled="parentLocked"
          >
            <option value="">Root (tanpa induk)</option>
            <option v-for="root in parentOptions" :key="root.id" :value="String(root.id)">
              {{ root.name }}
            </option>
          </select>
        </FormField>

        <FormField label="Ikon" :error="fieldErrors.icon">
          <select v-model="form.icon" class="select">
            <option v-for="key in ICON_KEYS" :key="key" :value="key">
              {{ key.charAt(0).toUpperCase() + key.slice(1) }}
            </option>
          </select>
        </FormField>

        <FormField label="Warna" :error="fieldErrors.color" hint="Latar ikon (hex, contoh #F5C542)">
          <div class="flex items-center gap-2">
            <input
              v-model="form.color"
              type="color"
              class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-line bg-white p-1"
              aria-label="Pilih warna"
            />
            <input
              v-model="form.color"
              type="text"
              class="input"
              :class="{ 'input-err': fieldErrors.color }"
              placeholder="#F5C542"
            />
          </div>
        </FormField>

        <!-- Gambar ikon opsional: bila ada, storefront menampilkan gambar ini
             menggantikan ikon vektor di atas. -->
        <FormField
          label="Gambar Ikon (opsional)"
          hint="Upload PNG/SVG utk menggantikan ikon vektor — tampil di kategori & beranda."
        >
          <div class="flex items-center gap-3">
            <div
              class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-full border border-line bg-white p-1"
              :style="{ backgroundColor: form.color }"
            >
              <img
                v-if="form.icon_image"
                :src="form.icon_image"
                alt="Gambar ikon kategori"
                class="max-h-full max-w-full object-contain"
              />
              <span v-else class="text-[10px] text-muted">Vektor</span>
            </div>
            <div class="flex flex-col gap-2">
              <label v-if="form.id" class="btn btn-outline btn-sm cursor-pointer">
                <input
                  type="file"
                  accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif"
                  class="hidden"
                  :disabled="uploadingIcon"
                  @change="pickIconFile"
                />
                {{ uploadingIcon ? 'Mengunggah…' : form.icon_image ? 'Ganti gambar' : 'Unggah gambar' }}
              </label>
              <span v-else class="text-[12px] text-muted">Simpan kategori dulu untuk mengunggah gambar.</span>
              <button
                v-if="form.icon_image"
                type="button"
                class="btn btn-ghost btn-sm text-bad"
                @click="removeIconFile"
              >
                Hapus gambar
              </button>
            </div>
          </div>
        </FormField>

        <div class="grid gap-4 sm:grid-cols-2">
          <FormField label="Urutan" :error="fieldErrors.sort_order">
            <input
              v-model="form.sort_order"
              type="number"
              name="sort_order"
              class="input"
              :class="{ 'input-err': fieldErrors.sort_order }"
            />
          </FormField>
          <div class="flex items-center gap-2 pt-6 text-sm text-ink">
            <input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-teal" />
            <span>Kategori aktif</span>
          </div>
          <label class="flex items-center gap-2 pt-2 text-sm text-ink">
            <input v-model="form.is_featured" type="checkbox" class="h-4 w-4 accent-teal" />
            <span>Tampilkan di beranda <span class="text-muted">(ikon bulat, maksimal 7)</span></span>
          </label>
        </div>
      </form>

      <template #footer>
        <button type="button" class="btn btn-outline" :disabled="savingForm" @click="modalOpen = false">
          Batal
        </button>
        <button type="button" class="btn btn-primary" :disabled="savingForm" @click="submitForm">
          <AppIcon v-if="savingForm" name="refresh" :size="16" class="animate-spin" />
          Simpan
        </button>
      </template>
    </UiModal>
  </div>
</template>
