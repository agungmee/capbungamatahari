<script setup lang="ts">
import { ApiError, apiDelete, apiGet, apiPatch, apiUpload, assetUrl } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { canDelete } from '@/utils/rbac';
import { useAuthStore } from '@/stores/auth';
import { formatDateTime } from '@cbm/shared';
import { computed, reactive, ref, watch } from 'vue';

/** Daftar video tutorial admin + modal player popup saat video diklik. */
interface TutorialItem {
  id: number;
  title: string;
  note: string | null;
  url: string;
  size_kb: number;
  created_at: string;
}

const toast = useToastStore();
const confirm = useConfirmStore();
const auth = useAuthStore();

const canManage = computed(() => canDelete(auth.user?.role ?? null));

const items = ref<TutorialItem[]>([]);
const loading = ref(true);
const loadError = ref('');

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<TutorialItem[]>('/admin/tutorials');
    items.value = data;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat daftar tutorial.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

// --- Modal player (video diputar di popup; v-if UiModal menghentikan saat ditutup) ---
const player = reactive({ open: false, item: null as TutorialItem | null });

function putar(item: TutorialItem) {
  player.item = item;
  player.open = true;
}

// --- Unggah ---
const uploadOpen = ref(false);
const uploading = ref(false);
const form = reactive({ title: '', note: '', fileName: '', file: null as File | null });
const uploadError = ref('');

function pickFile(event: Event) {
  const el = event.target as HTMLInputElement;
  const file = el.files?.[0] ?? null;
  form.file = file;
  form.fileName = file?.name ?? '';
}

function resetForm() {
  form.title = '';
  form.note = '';
  form.fileName = '';
  form.file = null;
  uploadError.value = '';
}

async function submitUpload() {
  uploadError.value = '';
  if (!form.title.trim()) { uploadError.value = 'Judul wajib diisi.'; return; }
  if (!form.file) { uploadError.value = 'Pilih file video terlebih dahulu.'; return; }

  uploading.value = true;
  try {
    const body = new FormData();
    body.append('title', form.title.trim());
    if (form.note.trim()) body.append('note', form.note.trim());
    body.append('file', form.file);
    await apiUpload('/admin/tutorials', body);
    toast.push('Video tutorial terunggah', 'success');
    uploadOpen.value = false;
    resetForm();
    await load();
  } catch (error) {
    uploadError.value = error instanceof ApiError ? error.message : 'Gagal mengunggah video.';
  } finally {
    uploading.value = false;
  }
}

async function hapus(item: TutorialItem) {
  const approved = await confirm.ask({
    title: 'Hapus video tutorial?',
    message: `Video "${item.title}" akan dihapus permanen dari server.`,
    confirmText: 'Ya, hapus',
  });
  if (!approved) return;
  try {
    await apiDelete(`/admin/tutorials/${item.id}`);
    toast.push('Video dihapus', 'success');
    if (player.item?.id === item.id) player.open = false;
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus video.', 'error');
  }
}

function formatUkuran(kb: number): string {
  return kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
}

watch(uploadOpen, (open) => { if (!open) resetForm(); });

load();
</script>

<template>
  <div>
    <PageHeader title="Tutorial" subtitle="Video panduan untuk admin — klik video untuk menonton">
      <template #actions>
        <button v-if="canManage" type="button" class="btn btn-primary" @click="uploadOpen = true">
          <AppIcon name="upload" :size="16" />
          Unggah Video
        </button>
      </template>
    </PageHeader>

    <div v-if="loadError && !loading" class="card flex flex-col items-center gap-3 p-8 text-center">
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else-if="loading" class="card">
      <SkeletonRows :rows="4" :cols="3" />
    </div>

    <div v-else-if="items.length === 0" class="card">
      <EmptyState
        title="Belum ada video tutorial"
        message="Unggah video panduan pertama agar tim bisa menontonnya kapan saja."
        icon="photo"
      />
    </div>

    <!-- Daftar video -->
    <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <div
        v-for="item in items"
        :key="item.id"
        class="group card cursor-pointer overflow-hidden p-0 transition hover:shadow-md"
        role="button"
        tabindex="0"
        :aria-label="`Tonton ${item.title}`"
        @click="putar(item)"
        @keydown.enter="putar(item)"
      >
        <!-- Preview mini: frame pertama video (poster alami) -->
        <div class="relative aspect-video bg-surface">
          <video
            :src="assetUrl(item.url)"
            preload="metadata"
            muted
            class="h-full w-full object-cover"
          />
          <span
            class="absolute inset-0 flex items-center justify-center bg-black/35 opacity-0 transition group-hover:opacity-100"
          >
            <span class="flex h-12 w-12 items-center justify-center rounded-full bg-white/95">
              <AppIcon name="play" :size="22" class="text-ink" />
            </span>
          </span>
        </div>
        <div class="p-3">
          <div class="flex items-start justify-between gap-2">
            <p class="line-clamp-2 text-[14px] font-600 text-ink">{{ item.title }}</p>
            <button
              v-if="canManage"
              type="button"
              class="shrink-0 rounded-md p-1 text-muted hover:bg-paper hover:text-bad"
              aria-label="Hapus video"
              @click.stop="hapus(item)"
            >
              <AppIcon name="trash" :size="16" />
            </button>
          </div>
          <p v-if="item.note" class="mt-0.5 line-clamp-2 text-[12px] text-muted">{{ item.note }}</p>
          <p class="mt-1.5 text-[11px] text-muted">
            {{ formatDateTime(item.created_at) }} · {{ formatUkuran(item.size_kb) }}
          </p>
        </div>
      </div>
    </div>

    <!-- Modal player video -->
    <UiModal
      :open="player.open"
      :title="player.item?.title ?? 'Tutorial'"
      size="lg"
      @close="player.open = false"
    >
      <div v-if="player.item">
        <video
          :key="player.item.id"
          :src="assetUrl(player.item.url)"
          controls
          autoplay
          playsinline
          preload="auto"
          class="aspect-video w-full rounded-md bg-black"
        />
        <p v-if="player.item.note" class="mt-3 text-[13px] text-muted">{{ player.item.note }}</p>
        <p class="mt-1 text-[12px] text-muted">
          {{ formatDateTime(player.item.created_at) }} · {{ formatUkuran(player.item.size_kb) }}
        </p>
      </div>
      <template #footer>
        <button type="button" class="btn btn-ghost" @click="player.open = false">Tutup</button>
      </template>
    </UiModal>

    <!-- Modal unggah -->
    <UiModal
      :open="uploadOpen"
      title="Unggah Video Tutorial"
      size="md"
      @close="uploadOpen = false"
    >
      <div class="space-y-3">
        <div>
          <label class="mb-1 block text-[13px] font-600 text-ink">Judul</label>
          <input
            v-model="form.title"
            type="text"
            class="w-full rounded-md border border-line px-3 py-2 text-[15px]"
            placeholder="mis. Cara Memproses Pesanan"
            maxlength="150"
          />
        </div>
        <div>
          <label class="mb-1 block text-[13px] font-600 text-ink">Keterangan (opsional)</label>
          <textarea
            v-model="form.note"
            rows="2"
            class="w-full rounded-md border border-line px-3 py-2 text-[15px]"
            placeholder="Singkatan isi video…"
            maxlength="500"
          />
        </div>
        <div>
          <label class="mb-1 block text-[13px] font-600 text-ink">File video (MP4/WebM, maks 100 MB)</label>
          <input
            type="file"
            accept="video/mp4,video/webm,video/quicktime,video/ogg"
            class="w-full rounded-md border border-line px-3 py-2 text-[14px] file:mr-3 file:rounded file:border-0 file:bg-paper file:px-3 file:py-1 file:text-[13px] file:font-600"
            @change="pickFile"
          />
          <p v-if="form.fileName" class="mt-1 text-[12px] text-muted">Terpilih: {{ form.fileName }}</p>
        </div>
        <p v-if="uploadError" class="text-[12px] text-danger">{{ uploadError }}</p>
      </div>
      <template #footer>
        <button type="button" class="btn btn-ghost" :disabled="uploading" @click="uploadOpen = false">
          Batal
        </button>
        <button type="button" class="btn btn-primary" :disabled="uploading" @click="submitUpload">
          <AppIcon v-if="uploading" name="refresh" :size="16" class="animate-spin" />
          {{ uploading ? 'Mengunggah…' : 'Unggah' }}
        </button>
      </template>
    </UiModal>
  </div>
</template>
