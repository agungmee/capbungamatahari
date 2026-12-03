<script setup lang="ts">
/**
 * Daftar campaign flash sale — contract: GET/DELETE /admin/flash-sales.
 * Detail + input produk per campaign ada di halaman edit (/flash-sale/:id).
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';

import type { AdminFlashSaleCampaign, FlashSaleStatus } from '@/api/admin-types';
import { ApiError, apiDelete, apiGet } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { formatDate, formatRupiah } from '@cbm/shared';

const toast = useToastStore();
const confirm = useConfirmStore();
const router = useRouter();

const campaigns = ref<AdminFlashSaleCampaign[]>([]);
const loading = ref(true);
const loadError = ref('');

const STATUS_LABEL: Record<FlashSaleStatus, string> = {
  berlangsung: 'Berlangsung',
  terjadwal: 'Terjadwal',
  selesai: 'Selesai',
  nonaktif: 'Nonaktif',
};

const STATUS_CLASS: Record<FlashSaleStatus, string> = {
  berlangsung: 'bg-[#EE4D2D]/12 text-[#C1391B]',
  terjadwal: 'bg-teal/12 text-teal',
  selesai: 'border border-line bg-paper text-muted',
  nonaktif: 'border border-line bg-paper text-muted',
};

const running = computed(() => campaigns.value.filter((c) => c.status === 'berlangsung'));

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<AdminFlashSaleCampaign[]>('/admin/flash-sales');
    campaigns.value = data;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat campaign.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

onMounted(load);

function periodLabel(c: AdminFlashSaleCampaign): string {
  const start = c.starts_at ? formatDate(c.starts_at) : '';
  const end = c.ends_at ? formatDate(c.ends_at) : '';
  if (start && end) return `${start} – ${end}`;
  if (start) return `Mulai ${start}`;
  if (end) return `Sampai ${end}`;
  return 'Kapan saja';
}

async function remove(c: AdminFlashSaleCampaign): Promise<void> {
  const ok = await confirm.ask({
    title: `Hapus "${c.name}"?`,
    message: `Semua produk dalam campaign (${c.items_count}) ikut dihapus.`,
    confirmText: 'Ya, hapus',
    danger: true,
  });
  if (!ok) return;

  try {
    await apiDelete(`/admin/flash-sales/${c.id}`);
    campaigns.value = campaigns.value.filter((item) => item.id !== c.id);
    toast.push('Campaign dihapus.', 'success');
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus campaign.', 'error');
  }
}

function openCreate(): void {
  void router.push('/flash-sale/baru');
}
</script>

<template>
  <div>
    <PageHeader title="Flash Sale" subtitle="Campaign diskon kilat — atur periode lalu masukkan produk per campaign.">
      <button type="button" class="btn btn-primary" @click="openCreate">
        <AppIcon name="plus" :size="16" />
        Buat Campaign
      </button>
    </PageHeader>

    <div v-if="loading" class="card">
      <SkeletonRows :rows="4" :cols="5" />
    </div>

    <div v-else-if="loadError" class="card">
      <EmptyState icon="alert" title="Gagal memuat campaign" :message="loadError">
        <template #action>
          <button type="button" class="btn btn-outline btn-sm" @click="load">Coba lagi</button>
        </template>
      </EmptyState>
    </div>

    <EmptyState
      v-else-if="campaigns.length === 0"
      icon="bolt"
      title="Belum ada campaign flash sale"
      message="Buat campaign, tentukan periode, lalu masukkan produk dengan harga flash."
    >
      <template #action>
        <button type="button" class="btn btn-primary btn-sm" @click="openCreate">
          <AppIcon name="plus" :size="14" />
          Buat Campaign
        </button>
      </template>
    </EmptyState>

    <template v-else>
      <p v-if="running.length" class="mb-3 text-sm text-muted">
        <span class="font-semibold text-ink">{{ running.length }} campaign berlangsung</span>
        — produk tampil di halaman utama storefront.
      </p>

      <div class="table-wrap card">
        <table class="table">
          <thead>
            <tr>
              <th class="th">Nama</th>
              <th class="th">Periode</th>
              <th class="th">Status</th>
              <th class="th">Produk</th>
              <th class="th">Urutan</th>
              <th class="th text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in campaigns" :key="c.id">
              <td class="td font-semibold text-ink">{{ c.name }}</td>
              <td class="td text-muted">{{ periodLabel(c) }}</td>
              <td class="td">
                <span class="badge" :class="STATUS_CLASS[c.status]">{{ STATUS_LABEL[c.status] }}</span>
              </td>
              <td class="td">
                {{ c.items_count }} produk
                <span v-if="c.items_count === 0" class="text-bad">· belum ada produk</span>
              </td>
              <td class="td text-muted">{{ c.sort_order }}</td>
              <td class="td">
                <div class="flex justify-end gap-2">
                  <button type="button" class="btn btn-outline btn-sm" @click="router.push(`/flash-sale/${c.id}`)">
                    <AppIcon name="pencil" :size="14" />
                    Edit
                  </button>
                  <button type="button" class="btn btn-ghost btn-sm text-bad" @click="remove(c)">
                    <AppIcon name="trash" :size="14" />
                    Hapus
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>
