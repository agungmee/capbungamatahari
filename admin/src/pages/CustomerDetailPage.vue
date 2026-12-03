<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

import type { CustomerDetail } from '@/api/admin-types';
import { ApiError, apiGet } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import { useToastStore } from '@/stores/toast';
import { formatDate, formatDateTime, formatRupiah } from '@cbm/shared';

const route = useRoute();
const toast = useToastStore();

const detail = ref<CustomerDetail | null>(null);
const loading = ref(true);
const loadError = ref('');

const customerId = computed(() => String(route.params.id));

async function load() {
  loading.value = true;
  loadError.value = '';
  detail.value = null;
  try {
    const response = await apiGet<CustomerDetail>(`/admin/customers/${customerId.value}`);
    detail.value = response.data;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat pelanggan.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

onMounted(load);
watch(customerId, load);
</script>

<template>
  <div>
    <PageHeader :title="detail?.name ?? 'Detail Pelanggan'" subtitle="Profil, alamat, dan riwayat pesanan">
      <template #actions>
        <router-link to="/pelanggan" class="btn btn-outline">Kembali</router-link>
        <button type="button" class="btn btn-outline" :disabled="loading" @click="load">
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
      </template>
    </PageHeader>

    <div
      v-if="loadError && !loading && !detail"
      class="card flex flex-col items-center gap-3 p-8 text-center"
    >
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else-if="loading" class="grid gap-5" aria-busy="true">
      <div class="card p-5">
        <div class="h-3 w-32 animate-pulse rounded bg-line"></div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          <div v-for="n in 6" :key="n" class="h-4 w-40 animate-pulse rounded bg-line"></div>
        </div>
      </div>
      <div class="card">
        <SkeletonRows :rows="4" :cols="4" />
      </div>
    </div>

    <div v-else-if="detail" class="grid gap-5">
      <section class="card p-5">
        <h2 class="section-title">Profil</h2>
        <dl class="mt-3 grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
          <div>
            <dt class="label">Nama</dt>
            <dd class="text-sm text-ink">{{ detail.name }}</dd>
          </div>
          <div>
            <dt class="label">Email</dt>
            <dd class="text-sm text-ink">{{ detail.email ?? '—' }}</dd>
          </div>
          <div>
            <dt class="label">Telepon</dt>
            <dd class="text-sm text-ink">{{ detail.phone ?? '—' }}</dd>
          </div>
          <div>
            <dt class="label">Terdaftar</dt>
            <dd class="text-sm text-ink">
              {{ detail.created_at ? formatDate(detail.created_at) : '—' }}
            </dd>
          </div>
          <div>
            <dt class="label">Total Belanja</dt>
            <dd class="text-sm text-ink">{{ formatRupiah(detail.total_spent) }}</dd>
          </div>
          <div>
            <dt class="label">Jumlah Pesanan</dt>
            <dd class="text-sm text-ink">{{ detail.orders_count }}</dd>
          </div>
          <div>
            <dt class="label">Pesanan Terakhir</dt>
            <dd class="text-sm text-ink">
              {{ detail.last_order_at ? formatDateTime(detail.last_order_at) : '—' }}
            </dd>
          </div>
        </dl>
      </section>

      <section v-if="detail.addresses?.length" class="card p-5">
        <h2 class="section-title">Alamat</h2>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
          <div
            v-for="(address, index) in detail.addresses ?? []"
            :key="address.id ?? index"
            class="rounded-lg border border-line p-4"
          >
            <div class="flex items-center justify-between gap-2">
              <span class="chip chip-on">{{ address.label }}</span>
              <span v-if="address.is_default" class="badge bg-teal/12 text-teal-dark">
                Utama
              </span>
            </div>
            <p class="mt-2 text-sm font-medium text-ink">{{ address.recipient }}</p>
            <p class="text-xs text-muted">{{ address.phone }}</p>
            <p class="mt-2 text-sm text-ink">{{ address.province }}, {{ address.city }}</p>
            <p class="text-sm text-ink">Kec. {{ address.district }} · {{ address.postal_code }}</p>
            <p class="mt-1 text-xs text-muted">{{ address.detail }}</p>
          </div>
        </div>
      </section>

      <section class="card p-5">
        <h2 class="section-title">Riwayat Pesanan</h2>
        <div v-if="detail.orders?.length" class="table-wrap mt-3">
          <table class="table">
            <thead>
              <tr>
                <th class="th">Pesanan</th>
                <th class="th">Tanggal</th>
                <th class="th">Status</th>
                <th class="th text-right">Total</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="order in detail.orders ?? []" :key="order.id">
                <td class="td">
                  <router-link
                    :to="`/pesanan/${order.id}`"
                    class="font-medium text-teal hover:text-teal-dark hover:underline"
                  >
                    {{ order.order_number }}
                  </router-link>
                </td>
                <td class="td whitespace-nowrap">{{ formatDateTime(order.created_at) }}</td>
                <td class="td">
                  <StatusPill :status="order.status" />
                </td>
                <td class="td whitespace-nowrap text-right">{{ formatRupiah(order.total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <EmptyState
          v-else
          icon="receipt"
          title="Belum ada pesanan"
          message="Riwayat pesanan pelanggan ini akan tampil di sini."
        />
      </section>
    </div>
  </div>
</template>
