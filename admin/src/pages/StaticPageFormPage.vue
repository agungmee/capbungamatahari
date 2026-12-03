<script setup lang="ts">
/**
 * Buat/edit halaman statis — contract: GET/POST/PUT /admin/pages {slug, title, body}.
 * Mode edit bila route punya :id; GET by id dipakai walau baris contract hanya
 * menulis pola umum /admin/pages.
 */
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import type { StaticPage, StaticPageInput } from '@/api/admin-types';
import { ApiError, apiGet, apiPost, apiPut } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import { useToastStore } from '@/stores/toast';

const route = useRoute();
const router = useRouter();
const toast = useToastStore();

const pageId = computed(() => (typeof route.params.id === 'string' ? route.params.id : ''));
const isEdit = computed(() => pageId.value !== '');

const SLUG_PATTERN = /^[a-z0-9]+(-[a-z0-9]+)*$/;

const form = reactive<StaticPageInput>({ slug: '', title: '', body: '' });
const errors = ref<Record<string, string>>({});
const loading = ref(false);
const loadError = ref('');
const saving = ref(false);

async function load(): Promise<void> {
  if (!isEdit.value) return;
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<StaticPage>(`/admin/pages/${pageId.value}`);
    form.slug = data.slug;
    form.title = data.title;
    form.body = data.body;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat halaman.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

function clearError(field: string): void {
  if (!(field in errors.value)) return;
  const next: Record<string, string> = {};
  for (const [key, value] of Object.entries(errors.value)) {
    if (key !== field) next[key] = value;
  }
  errors.value = next;
}

function validate(): boolean {
  const next: Record<string, string> = {};
  const slug = form.slug.trim();
  if (!slug) {
    next.slug = 'Slug wajib diisi.';
  } else if (!SLUG_PATTERN.test(slug)) {
    next.slug = 'Slug hanya huruf kecil, angka, dan minus, dipisah tanda minus (contoh: syarat-ketentuan).';
  }
  if (!form.title.trim()) next.title = 'Judul wajib diisi.';
  if (!form.body.trim()) next.body = 'Isi halaman wajib diisi.';
  errors.value = next;
  return Object.keys(next).length === 0;
}

async function save(): Promise<void> {
  if (!validate()) return;
  saving.value = true;
  const payload: StaticPageInput = {
    slug: form.slug.trim(),
    title: form.title.trim(),
    body: form.body,
  };
  try {
    if (isEdit.value) {
      await apiPut<StaticPage>(`/admin/pages/${pageId.value}`, payload);
    } else {
      await apiPost<StaticPage>('/admin/pages', payload);
    }
    toast.push(isEdit.value ? 'Halaman diperbarui' : 'Halaman dibuat', 'success');
    await router.push('/halaman');
  } catch (error) {
    if (error instanceof ApiError && error.status === 422) {
      const fieldErrors = error.fieldErrors;
      if (Object.keys(fieldErrors).length > 0) {
        errors.value = fieldErrors;
      } else {
        toast.push(error.message, 'error');
      }
    } else {
      toast.push(error instanceof ApiError ? error.message : 'Gagal menyimpan halaman.', 'error');
    }
  } finally {
    saving.value = false;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader
      :title="isEdit ? 'Edit Halaman' : 'Tambah Halaman'"
      subtitle="Konten ditulis dengan Markdown ringan"
    >
      <template #actions>
        <button type="button" class="btn btn-outline" @click="router.push('/halaman')">
          Kembali ke daftar
        </button>
      </template>
    </PageHeader>

    <div v-if="loading" class="card" aria-busy="true">
      <SkeletonRows :rows="8" :cols="3" />
    </div>

    <div v-else-if="loadError" class="card flex flex-col items-center gap-3 p-8 text-center">
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <div class="flex gap-2">
        <button type="button" class="btn btn-outline" @click="router.push('/halaman')">
          Kembali ke daftar
        </button>
        <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
      </div>
    </div>

    <div v-else class="card max-w-3xl p-5">
      <form class="grid gap-4" novalidate @submit.prevent="save">
        <FormField
          label="Slug"
          required
          hint="Huruf kecil, angka, dan minus (contoh: syarat-ketentuan)."
          :error="errors.slug"
        >
          <input
            v-model="form.slug"
            type="text"
            class="input font-mono"
            :class="{ 'input-err': errors.slug }"
            placeholder="syarat-ketentuan"
            @input="clearError('slug')"
          />
        </FormField>

        <FormField label="Judul" required :error="errors.title">
          <input
            v-model="form.title"
            type="text"
            class="input"
            :class="{ 'input-err': errors.title }"
            placeholder="Judul halaman"
            @input="clearError('title')"
          />
        </FormField>

        <FormField label="Isi" required hint="Markdown ringan" :error="errors.body">
          <textarea
            v-model="form.body"
            rows="18"
            class="textarea font-mono text-sm"
            :class="{ 'input-err': errors.body }"
            placeholder="# Judul bagian&#10;Tulis isi halaman di sini…"
            @input="clearError('body')"
          ></textarea>
        </FormField>

        <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-4">
          <button type="button" class="btn btn-outline" :disabled="saving" @click="router.push('/halaman')">
            Batal
          </button>
          <button type="submit" class="btn btn-primary" :disabled="saving">
            <AppIcon v-if="saving" name="refresh" :size="16" class="animate-spin" />
            {{ saving ? 'Menyimpan…' : 'Simpan' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
