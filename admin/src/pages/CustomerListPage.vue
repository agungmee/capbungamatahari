<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue';

import type { CustomerRow } from '@/api/admin-types';
import type { Meta } from '@cbm/shared';
import { ApiError, apiGet } from '@/api/client';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import PaginationNav from '@/components/ui/PaginationNav.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import { useToastStore } from '@/stores/toast';
import { formatDateTime, formatRupiah } from '@cbm/shared';

const toast = useToastStore();

const search = ref('');
const page = ref(1);
const rows = ref<CustomerRow[]>([]);
const meta = ref<Meta | null>(null);
const loading = ref(true);

let searchTimer: ReturnType<typeof setTimeout> | undefined;
let requestSeq = 0;

async function load() {
  const seq = ++requestSeq;
  loading.value = true;
  try {
    const response = await apiGet<CustomerRow[]>('/admin/customers', {
      search: search.value.trim(),
      page: page.value,
    });
    if (seq !== requestSeq) return;
    rows.value = response.data;
    meta.value = response.meta ?? null;
  } catch (error) {
    if (seq !== requestSeq) return;
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat pelanggan.', 'error');
  } finally {
    if (seq === requestSeq) loading.value = false;
  }
}

// Pencarian debounce 300 ms (PRD §8.5) — selalu kembali ke halaman pertama.
watch(search, () => {
  if (searchTimer) clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    page.value = 1;
    load();
  }, 300);
});

function changePage(next: number) {
  page.value = next;
  load();
}

onMounted(load);
onUnmounted(() => {
  if (searchTimer) clearTimeout(searchTimer);
});
</script>

<template>
  <div>
    <PageHeader title="Pelanggan" subtitle="Daftar pelanggan toko" />

    <div class="card mb-4 p-4">
      <div class="flex flex-wrap gap-3">
        <div class="w-full sm:max-w-sm">
          <FormField label="Cari pelanggan">
            <input
              v-model="search"
              type="search"
              class="input"
              placeholder="Nama, email, atau telepon…"
            />
          </FormField>
        </div>
      </div>
    </div>

    <div class="card">
      <SkeletonRows v-if="loading" :rows="6" :cols="6" />
      <EmptyState
        v-else-if="rows.length === 0"
        icon="users"
        :title="search.trim() ? 'Pelanggan tidak ditemukan' : 'Belum ada pelanggan'"
        :message="
          search.trim()
            ? 'Coba kata kunci lain untuk menemukan pelanggan.'
            : 'Pelanggan yang mendaftar akan tampil di sini.'
        "
      />
      <template v-else>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th class="th">Nama</th>
                <th class="th">Telepon</th>
                <th class="th text-right">Jumlah Pesanan</th>
                <th class="th text-right">Total Belanja</th>
                <th class="th">Pesanan Terakhir</th>
                <th class="th text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="customer in rows" :key="customer.id">
                <td class="td">
                  <p class="font-medium text-ink">{{ customer.name }}</p>
                  <p v-if="customer.email" class="text-xs text-muted">{{ customer.email }}</p>
                </td>
                <td class="td whitespace-nowrap">{{ customer.phone ?? '—' }}</td>
                <td class="td text-right">{{ customer.orders_count }}</td>
                <td class="td whitespace-nowrap text-right">
                  {{ formatRupiah(customer.total_spent) }}
                </td>
                <td class="td whitespace-nowrap">
                  {{ customer.last_order_at ? formatDateTime(customer.last_order_at) : '—' }}
                </td>
                <td class="td text-right">
                  <router-link :to="`/pelanggan/${customer.id}`" class="btn btn-outline btn-sm">
                    Lihat
                  </router-link>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <PaginationNav
          :page="page"
          :last-page="meta?.last_page ?? 1"
          :total="meta?.total"
          :per-page="meta?.per_page"
          @change="changePage"
        />
      </template>
    </div>
  </div>
</template>
