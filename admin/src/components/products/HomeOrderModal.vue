<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import { ApiError, apiGet, apiPut, assetUrl } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { useToastStore } from '@/stores/toast';

/**
 * Atur urutan produk di section "Semua Produk" beranda storefront.
 * Seret baris (desktop), atau pakai tombol naik/turun & nomor posisi (HP).
 */
interface HomeOrderRow {
  id: number;
  name: string;
  slug: string;
  image: string | null;
  home_position: number | null;
}

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();

const toast = useToastStore();
const items = ref<HomeOrderRow[]>([]);
const loading = ref(false);
const saving = ref(false);
const dirty = ref(false);
const filter = ref('');

const filtered = computed(() => {
  const q = filter.value.trim().toLowerCase();
  return items.value
    .map((item, index) => ({ item, index }))
    .filter(({ item }) => q === '' || item.name.toLowerCase().includes(q));
});

async function load() {
  loading.value = true;
  try {
    const { data } = await apiGet<HomeOrderRow[]>('/admin/products/home-order');
    items.value = data;
    dirty.value = false;
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat urutan produk.', 'error');
  } finally {
    loading.value = false;
  }
}

watch(
  () => props.open,
  (open) => {
    if (open) {
      filter.value = '';
      load();
    }
  },
);

function moveTo(from: number, to: number) {
  const target = Math.max(0, Math.min(items.value.length - 1, to));
  if (from === target) return;
  const next = [...items.value];
  const [moved] = next.splice(from, 1);
  next.splice(target, 0, moved!);
  items.value = next;
  dirty.value = true;
}

function onPositionInput(from: number, event: Event) {
  const input = event.target as HTMLInputElement;
  const id = items.value[from]?.id;
  const value = Number.parseInt(input.value, 10);
  if (Number.isFinite(value) && value >= 1) moveTo(from, value - 1);
  input.value = String(items.value.findIndex((item) => item.id === id) + 1);
}

/* ---------- Drag & drop (HTML5) ---------- */
const dragFrom = ref<number | null>(null);
const dragOver = ref<number | null>(null);

function onDragStart(index: number, event: DragEvent) {
  dragFrom.value = index;
  event.dataTransfer?.setData('text/plain', String(index));
  if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
}

function onDrop(index: number) {
  if (dragFrom.value !== null) moveTo(dragFrom.value, index);
  dragFrom.value = null;
  dragOver.value = null;
}

function onDragEnd() {
  dragFrom.value = null;
  dragOver.value = null;
}

/** Kembalikan ke urutan bawaan (terbaru dulu) — kosongkan semua posisi. */
async function resetOrder() {
  await save([]);
}

async function save(ids: number[] = items.value.map((item) => item.id)) {
  saving.value = true;
  try {
    const { data } = await apiPut<HomeOrderRow[]>('/admin/products/home-order', { ids });
    items.value = data;
    dirty.value = false;
    toast.push(ids.length ? 'Urutan beranda disimpan.' : 'Urutan dikembalikan ke terbaru dulu.', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menyimpan urutan.', 'error');
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <UiModal :open="open" title="Urutan Produk di Beranda" size="lg" @close="emit('close')">
    <p class="text-sm text-muted">
      Atur urutan produk di section <b>Semua Produk</b> halaman beranda. Seret baris, atau pakai
      tombol panah / ketik nomor posisi. Produk baru otomatis masuk di urutan paling bawah.
    </p>

    <input v-model="filter" type="search" class="input mt-3" placeholder="Cari produk di daftar…" />

    <div class="mt-3 max-h-[55vh] overflow-y-auto rounded-lg border border-line">
      <p v-if="loading" class="p-4 text-sm text-muted">Memuat…</p>
      <p v-else-if="filtered.length === 0" class="p-4 text-sm text-muted">Tidak ada produk aktif.</p>
      <ul v-else class="divide-y divide-line">
        <li
          v-for="{ item, index } in filtered"
          :key="item.id"
          class="flex items-center gap-2 bg-white px-2 py-1.5 transition-colors"
          :class="{
            'opacity-40': dragFrom === index,
            'bg-amber-50 ring-1 ring-amber-300 ring-inset': dragOver === index && dragFrom !== index,
          }"
          :draggable="filter === ''"
          @dragstart="onDragStart(index, $event)"
          @dragover.prevent="dragOver = index"
          @dragleave="dragOver === index && (dragOver = null)"
          @drop.prevent="onDrop(index)"
          @dragend="onDragEnd"
        >
          <span
            class="hidden shrink-0 cursor-grab px-1 text-muted sm:block"
            :class="{ invisible: filter !== '' }"
            title="Seret untuk memindah"
            aria-hidden="true"
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
              <circle cx="9" cy="6" r="1.6" /><circle cx="15" cy="6" r="1.6" />
              <circle cx="9" cy="12" r="1.6" /><circle cx="15" cy="12" r="1.6" />
              <circle cx="9" cy="18" r="1.6" /><circle cx="15" cy="18" r="1.6" />
            </svg>
          </span>
          <input
            :value="index + 1"
            type="number"
            min="1"
            :max="items.length"
            class="input h-8 w-14 shrink-0 px-1 text-center text-sm"
            aria-label="Posisi"
            @change="onPositionInput(index, $event)"
            @keydown.enter="($event.target as HTMLInputElement).blur()"
          />
          <img
            v-if="item.image"
            :src="assetUrl(item.image)"
            alt=""
            class="h-10 w-10 shrink-0 rounded object-cover"
            draggable="false"
          />
          <div v-else class="h-10 w-10 shrink-0 rounded bg-gray-100" />
          <p class="min-w-0 flex-1 truncate text-sm text-ink">{{ item.name }}</p>
          <button
            type="button"
            class="btn btn-ghost h-8 px-2 text-xs"
            :disabled="index === 0"
            title="Pindah ke paling atas"
            @click="moveTo(index, 0)"
          >
            Teratas
          </button>
          <button
            type="button"
            class="btn btn-ghost h-8 w-8 p-0"
            :disabled="index === 0"
            aria-label="Naik"
            @click="moveTo(index, index - 1)"
          >
            <AppIcon name="chevron-up" :size="16" />
          </button>
          <button
            type="button"
            class="btn btn-ghost h-8 w-8 p-0"
            :disabled="index === items.length - 1"
            aria-label="Turun"
            @click="moveTo(index, index + 1)"
          >
            <AppIcon name="chevron-down" :size="16" />
          </button>
        </li>
      </ul>
    </div>

    <template #footer>
      <button type="button" class="btn btn-ghost mr-auto" :disabled="saving || loading" @click="resetOrder">
        Reset ke terbaru dulu
      </button>
      <button type="button" class="btn btn-outline" @click="emit('close')">Tutup</button>
      <button type="button" class="btn btn-primary" :disabled="saving || loading || !dirty" @click="save()">
        {{ saving ? 'Menyimpan…' : 'Simpan Urutan' }}
      </button>
    </template>
  </UiModal>
</template>
