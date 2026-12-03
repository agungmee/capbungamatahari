<script setup lang="ts">
/**
 * Banner beranda — contract: GET/POST/PUT/DELETE /admin/banners.
 * Penyimpanan gambar multipart (deviasi: contract tidak menyebut endpoint upload banner).
 */
import { computed, onMounted, reactive, ref, watch } from 'vue';

import type { AdminBanner } from '@/api/admin-types';
import { ApiError, apiDelete, apiGet, apiPutUpload, apiUpload, assetUrl } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { useAuthStore } from '@/stores/auth';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { canDelete } from '@/utils/rbac';
import { formatDate } from '@cbm/shared';

const toast = useToastStore();
const confirm = useConfirmStore();
const auth = useAuthStore();

const allowDelete = computed(() => canDelete(auth.user?.role));

const MAX_FILE_BYTES = 2 * 1024 * 1024;

/* ---------- Daftar ---------- */

const banners = ref<AdminBanner[]>([]);
const loading = ref(true);
const loadError = ref('');

type StatusFilter = 'all' | 'active' | 'inactive';

const searchInput = ref('');
const search = ref('');
const statusFilter = ref<StatusFilter>('all');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(searchInput, (value) => {
  if (searchTimer !== undefined) clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    search.value = value.trim().toLowerCase();
  }, 300);
});

const visibleBanners = computed<AdminBanner[]>(() => {
  const keyword = search.value;
  return banners.value.filter((banner) => {
    const isActive = banner.is_active !== false;
    const statusOk =
      statusFilter.value === 'all' ||
      (statusFilter.value === 'active' && isActive) ||
      (statusFilter.value === 'inactive' && !isActive);
    if (!statusOk) return false;
    if (!keyword) return true;
    return [banner.title, banner.subtitle ?? '', banner.link].some((field) =>
      field.toLowerCase().includes(keyword),
    );
  });
});

function resetFilters(): void {
  searchInput.value = '';
  search.value = '';
  statusFilter.value = 'all';
}

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<AdminBanner[]>('/admin/banners');
    banners.value = data;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat banner.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

function periodLabel(banner: AdminBanner): string {
  const start = banner.starts_at ? formatDate(banner.starts_at) : '';
  const end = banner.ends_at ? formatDate(banner.ends_at) : '';
  if (start && end) return `${start} – ${end}`;
  if (start) return `Mulai ${start}`;
  if (end) return `Sampai ${end}`;
  return 'Selamanya';
}

/* ---------- Formulir ---------- */

interface BannerForm {
  title: string;
  subtitle: string;
  link: string;
  starts_at: string;
  ends_at: string;
  sort_order: string;
  is_active: boolean;
}

function emptyForm(): BannerForm {
  return {
    title: '',
    subtitle: '',
    link: '',
    starts_at: '',
    ends_at: '',
    sort_order: '0',
    is_active: true,
  };
}

/** "2026-10-13T10:00:00+07:00" -> "2026-10-13T10:00" (nilai input datetime-local). */
function toLocalInput(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (value: number): string => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

const modalOpen = ref(false);
const saving = ref(false);
const editing = ref<AdminBanner | null>(null);
const form = reactive<BannerForm>(emptyForm());
const errors = ref<Record<string, string>>({});

const imageFile = ref<File | null>(null);
const mobileFile = ref<File | null>(null);
const imageObjectUrl = ref('');
const mobileObjectUrl = ref('');

const imagePreview = computed(
  () => imageObjectUrl.value || (editing.value ? assetUrl(editing.value.image) : ''),
);
const mobilePreview = computed(
  () => mobileObjectUrl.value || (editing.value ? assetUrl(editing.value.mobile_image ?? '') : ''),
);

function clearFiles(): void {
  if (imageObjectUrl.value) URL.revokeObjectURL(imageObjectUrl.value);
  if (mobileObjectUrl.value) URL.revokeObjectURL(mobileObjectUrl.value);
  imageObjectUrl.value = '';
  mobileObjectUrl.value = '';
  imageFile.value = null;
  mobileFile.value = null;
}

function clearError(field: string): void {
  if (!(field in errors.value)) return;
  const next: Record<string, string> = {};
  for (const [key, value] of Object.entries(errors.value)) {
    if (key !== field) next[key] = value;
  }
  errors.value = next;
}

function pickFile(event: Event, target: 'image' | 'mobile_image'): void {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0] ?? null;
  const field = target;

  if (target === 'image') {
    if (imageObjectUrl.value) URL.revokeObjectURL(imageObjectUrl.value);
    imageObjectUrl.value = file ? URL.createObjectURL(file) : '';
    imageFile.value = file;
  } else {
    if (mobileObjectUrl.value) URL.revokeObjectURL(mobileObjectUrl.value);
    mobileObjectUrl.value = file ? URL.createObjectURL(file) : '';
    mobileFile.value = file;
  }

  if (file && file.size > MAX_FILE_BYTES) {
    errors.value = { ...errors.value, [field]: 'Ukuran gambar maksimal 2 MB.' };
  } else {
    clearError(field);
  }
}

function openCreate(): void {
  editing.value = null;
  Object.assign(form, emptyForm());
  clearFiles();
  errors.value = {};
  modalOpen.value = true;
}

function openEdit(banner: AdminBanner): void {
  editing.value = banner;
  Object.assign(form, {
    title: banner.title,
    subtitle: banner.subtitle ?? '',
    link: banner.link,
    starts_at: banner.starts_at ? toLocalInput(banner.starts_at) : '',
    ends_at: banner.ends_at ? toLocalInput(banner.ends_at) : '',
    sort_order: String(banner.sort_order ?? 0),
    is_active: banner.is_active !== false,
  });
  clearFiles();
  errors.value = {};
  modalOpen.value = true;
}

function closeModal(): void {
  modalOpen.value = false;
  clearFiles();
}

function validate(): boolean {
  const next: Record<string, string> = {};
  if (!form.title.trim()) next.title = 'Judul wajib diisi.';
  if (!form.link.trim()) next.link = 'Tautan wajib diisi.';
  if (!editing.value && !imageFile.value) next.image = 'Gambar wajib diunggah.';
  if (imageFile.value && imageFile.value.size > MAX_FILE_BYTES) {
    next.image = 'Ukuran gambar maksimal 2 MB.';
  }
  if (mobileFile.value && mobileFile.value.size > MAX_FILE_BYTES) {
    next.mobile_image = 'Ukuran gambar maksimal 2 MB.';
  }
  const sortRaw = form.sort_order.trim();
  const sort = Number(sortRaw);
  if (sortRaw === '' || !Number.isInteger(sort) || sort < 0) {
    next.sort_order = 'Urutan harus bilangan bulat 0 atau lebih.';
  }
  if (
    form.starts_at &&
    form.ends_at &&
    new Date(form.starts_at).getTime() >= new Date(form.ends_at).getTime()
  ) {
    next.ends_at = 'Waktu selesai tayang harus setelah waktu mulai.';
  }
  errors.value = next;
  return Object.keys(next).length === 0;
}

function buildFormData(): FormData {
  const data = new FormData();
  data.append('title', form.title.trim());
  data.append('subtitle', form.subtitle.trim());
  data.append('link', form.link.trim());
  data.append('starts_at', form.starts_at);
  data.append('ends_at', form.ends_at);
  data.append('sort_order', String(Number(form.sort_order)));
  data.append('is_active', form.is_active ? 'true' : 'false');
  if (imageFile.value) data.append('image', imageFile.value);
  if (mobileFile.value) data.append('mobile_image', mobileFile.value);
  return data;
}

async function save(): Promise<void> {
  if (!validate()) return;
  saving.value = true;
  try {
    const data = buildFormData();
    if (editing.value) {
      await apiPutUpload<AdminBanner>(`/admin/banners/${editing.value.id}`, data);
    } else {
      await apiUpload<AdminBanner>('/admin/banners', data);
    }
    toast.push('Banner berhasil disimpan', 'success');
    closeModal();
    await load();
  } catch (error) {
    if (error instanceof ApiError) {
      const fieldErrors = error.status === 422 ? error.fieldErrors : {};
      if (Object.keys(fieldErrors).length > 0) {
        errors.value = fieldErrors;
      } else {
        toast.push(error.message, 'error');
      }
    } else {
      toast.push('Terjadi kesalahan tak terduga. Coba lagi.', 'error');
    }
  } finally {
    saving.value = false;
  }
}

async function remove(banner: AdminBanner): Promise<void> {
  const approved = await confirm.ask({
    title: 'Hapus banner?',
    message: `Banner "${banner.title}" akan dihapus permanen.`,
    danger: true,
    confirmText: 'Ya, hapus',
  });
  if (!approved) return;
  try {
    await apiDelete(`/admin/banners/${banner.id}`);
    toast.push('Banner dihapus', 'success');
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus banner.', 'error');
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader title="Banner" subtitle="Banner promosi yang tampil di beranda toko">
      <template #actions>
        <button type="button" class="btn btn-outline" :disabled="loading" @click="load">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
        <button type="button" class="btn btn-primary" @click="openCreate">
          <AppIcon name="plus" :size="16" />
          Tambah Banner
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
          placeholder="Cari judul, subjudul, atau tautan"
          aria-label="Cari banner"
        />
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          type="button"
          class="chip"
          :class="{ 'chip-on': statusFilter === 'all' }"
          @click="statusFilter = 'all'"
        >
          Semua
        </button>
        <button
          type="button"
          class="chip"
          :class="{ 'chip-on': statusFilter === 'active' }"
          @click="statusFilter = 'active'"
        >
          Aktif
        </button>
        <button
          type="button"
          class="chip"
          :class="{ 'chip-on': statusFilter === 'inactive' }"
          @click="statusFilter = 'inactive'"
        >
          Nonaktif
        </button>
      </div>
    </div>

    <div v-if="loadError && !loading" class="card flex flex-col items-center gap-3 p-8 text-center">
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else-if="loading" class="card" aria-busy="true">
      <SkeletonRows :rows="4" :cols="4" />
    </div>

    <div v-else-if="banners.length === 0" class="card">
      <EmptyState
        title="Belum ada banner"
        message="Tambahkan banner promosi untuk ditampilkan di beranda toko."
        icon="photo"
      >
        <template #action>
          <button type="button" class="btn btn-primary" @click="openCreate">
            <AppIcon name="plus" :size="16" />
            Tambah Banner
          </button>
        </template>
      </EmptyState>
    </div>

    <div v-else-if="visibleBanners.length === 0" class="card">
      <EmptyState
        title="Tidak ditemukan"
        message="Tidak ada banner yang cocok dengan pencarian atau filter status."
      >
        <template #action>
          <button type="button" class="btn btn-outline btn-sm" @click="resetFilters">
            Bersihkan filter
          </button>
        </template>
      </EmptyState>
    </div>

    <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <article v-for="banner in visibleBanners" :key="banner.id" class="card overflow-hidden">
        <div class="relative">
          <img
            v-if="banner.image"
            :src="assetUrl(banner.image)"
            :alt="banner.title"
            loading="lazy"
            class="aspect-[16/7] w-full bg-paper object-cover"
          />
          <div
            v-else
            class="flex aspect-[16/7] w-full items-center justify-center bg-paper text-muted"
          >
            <AppIcon name="photo" :size="28" />
          </div>
          <span
            class="badge absolute top-3 left-3"
            :class="
              banner.is_active !== false
                ? 'bg-ok/12 text-[#277a53]'
                : 'border border-line bg-paper text-muted'
            "
          >
            {{ banner.is_active !== false ? 'Aktif' : 'Nonaktif' }}
          </span>
        </div>

        <div class="flex flex-col gap-2 p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="truncate text-sm font-semibold text-ink">{{ banner.title }}</p>
              <p v-if="banner.subtitle" class="truncate text-xs text-muted">
                {{ banner.subtitle }}
              </p>
            </div>
            <span class="badge border border-line bg-paper text-muted">
              Urut {{ banner.sort_order }}
            </span>
          </div>

          <a
            :href="banner.link"
            target="_blank"
            rel="noopener"
            class="break-all text-xs text-teal hover:underline"
          >
            {{ banner.link }}
          </a>

          <p class="flex items-center gap-1.5 text-xs text-muted">
            <AppIcon name="calendar" :size="14" />
            {{ periodLabel(banner) }}
          </p>

          <div class="mt-1 flex justify-end gap-2 border-t border-line pt-3">
            <button type="button" class="btn btn-outline btn-sm" @click="openEdit(banner)">
              <AppIcon name="pencil" :size="14" />
              Edit
            </button>
            <button
              v-if="allowDelete"
              type="button"
              class="btn btn-ghost btn-sm text-bad"
              @click="remove(banner)"
            >
              <AppIcon name="trash" :size="14" />
              Hapus
            </button>
          </div>
        </div>
      </article>
    </div>

    <UiModal
      :open="modalOpen"
      :title="editing ? 'Edit Banner' : 'Tambah Banner'"
      size="lg"
      @close="closeModal"
    >
      <form class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="save">
        <div class="sm:col-span-2">
          <FormField label="Judul" required :error="errors.title">
            <input
              v-model="form.title"
              type="text"
              class="input"
              :class="{ 'input-err': errors.title }"
              placeholder="Contoh: Promo Lebaran"
              @input="clearError('title')"
            />
          </FormField>
        </div>

        <div class="sm:col-span-2">
          <FormField label="Subjudul" :error="errors.subtitle">
            <input
              v-model="form.subtitle"
              type="text"
              class="input"
              placeholder="Teks pendamping (opsional)"
            />
          </FormField>
        </div>

        <div class="sm:col-span-2">
          <FormField
            label="Tautan"
            required
            hint="Diawali / (halaman internal) atau https:// (luar)."
            :error="errors.link"
          >
            <input
              v-model="form.link"
              type="text"
              class="input"
              :class="{ 'input-err': errors.link }"
              placeholder="/promo"
              @input="clearError('link')"
            />
          </FormField>
        </div>

        <div>
          <FormField
            label="Gambar"
            :required="!editing"
            hint="Format gambar, maksimal 2 MB."
            :error="errors.image"
          >
            <input
              type="file"
              accept="image/*"
              class="input"
              :class="{ 'input-err': errors.image }"
              @change="pickFile($event, 'image')"
            />
          </FormField>
          <div
            v-if="imagePreview"
            class="mt-2 overflow-hidden rounded-lg border border-line bg-paper"
          >
            <img
              :src="imagePreview"
              alt="Pratinjau gambar banner"
              class="aspect-[16/7] w-full object-cover"
            />
          </div>
        </div>

        <div>
          <FormField
            label="Gambar seluler"
            hint="Opsional, maksimal 2 MB."
            :error="errors.mobile_image"
          >
            <input
              type="file"
              accept="image/*"
              class="input"
              :class="{ 'input-err': errors.mobile_image }"
              @change="pickFile($event, 'mobile_image')"
            />
          </FormField>
          <div
            v-if="mobilePreview"
            class="mt-2 inline-block overflow-hidden rounded-lg border border-line bg-paper"
          >
            <img
              :src="mobilePreview"
              alt="Pratinjau gambar seluler"
              class="max-h-40 w-auto object-contain"
            />
          </div>
        </div>

        <FormField label="Mulai tayang" :error="errors.starts_at" hint="Kosongkan bila tidak diatur.">
          <input
            v-model="form.starts_at"
            type="datetime-local"
            class="input"
            :class="{ 'input-err': errors.starts_at }"
            @input="clearError('starts_at')"
          />
        </FormField>

        <FormField label="Selesai tayang" :error="errors.ends_at" hint="Kosongkan untuk selamanya.">
          <input
            v-model="form.ends_at"
            type="datetime-local"
            class="input"
            :class="{ 'input-err': errors.ends_at }"
            @input="clearError('ends_at')"
          />
        </FormField>

        <FormField label="Urutan tampil" :error="errors.sort_order" hint="Lebih kecil tampil lebih awal.">
          <input
            v-model="form.sort_order"
            type="number"
            min="0"
            step="1"
            class="input"
            :class="{ 'input-err': errors.sort_order }"
            @input="clearError('sort_order')"
          />
        </FormField>

        <FormField label="Status">
          <span class="flex items-center gap-2 pt-1">
            <input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-teal" />
            <span class="text-sm text-ink">Banner aktif ditampilkan</span>
          </span>
        </FormField>
      </form>

      <template #footer>
        <button type="button" class="btn btn-outline" :disabled="saving" @click="closeModal">
          Batal
        </button>
        <button type="button" class="btn btn-primary" :disabled="saving" @click="save">
          <AppIcon v-if="saving" name="refresh" :size="16" class="animate-spin" />
          {{ saving ? 'Menyimpan…' : 'Simpan' }}
        </button>
      </template>
    </UiModal>
  </div>
</template>
