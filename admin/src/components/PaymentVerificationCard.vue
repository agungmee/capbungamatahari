<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';

import type { AdminOrder } from '@/api/admin-types';
import { ApiError, apiBlob, apiPost } from '@/api/client';
import { useToastStore } from '@/stores/toast';
import AppIcon from '@/components/ui/AppIcon.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { PAYMENT_LABELS, formatDateTime, formatRupiah } from '@cbm/shared';

/**
 * Verifikasi pembayaran manual (transfer BCA / QRIS statis).
 * Admin mencocokkan nominal unik + kode pembayaran dengan mutasi rekening /
 * riwayat QRIS, melihat bukti dari pelanggan, lalu Terima (→ Dibayar) atau
 * Tolak (alasan tampil di halaman pembayaran pelanggan).
 */
const props = defineProps<{ order: AdminOrder; canVerify: boolean }>();
const emit = defineEmits<{ updated: [order: AdminOrder] }>();
const toast = useToastStore();

const payment = computed(() => props.order.payment);
const status = computed(() => payment.value?.status ?? 'pending');
const awaiting = computed(() => props.order.status === 'menunggu_pembayaran');
const uniqueCode = computed(() => String(payment.value?.unique_code ?? 0).padStart(3, '0'));

const STATUS_META: Record<string, { label: string; cls: string }> = {
  pending: { label: 'Belum ada bukti', cls: 'bg-warn/15 text-warn' },
  awaiting_verification: { label: 'Perlu verifikasi', cls: 'bg-teal/15 text-teal-dark' },
  rejected: { label: 'Bukti ditolak', cls: 'bg-bad/15 text-bad' },
  success: { label: 'Lunas', cls: 'bg-ok/15 text-ok' },
};
const statusMeta = computed(() => STATUS_META[status.value] ?? { label: status.value, cls: 'bg-line text-muted' });

/* ---------- Bukti (privat → blob URL) ---------- */
const proofUrl = ref<string | null>(null);
const proofIsPdf = ref(false);
const proofLoading = ref(false);
const proofError = ref('');
const zoom = ref(false);

async function loadProof() {
  revoke();
  proofError.value = '';
  const p = payment.value?.proof;
  if (!p) return;
  proofLoading.value = true;
  try {
    const blob = await apiBlob(p.url);
    proofIsPdf.value = p.is_pdf || blob.type === 'application/pdf';
    proofUrl.value = URL.createObjectURL(blob);
  } catch (error) {
    proofError.value = error instanceof ApiError ? error.message : 'Gagal memuat bukti.';
  } finally {
    proofLoading.value = false;
  }
}
function revoke() {
  if (proofUrl.value) URL.revokeObjectURL(proofUrl.value);
  proofUrl.value = null;
}
watch(() => payment.value?.proof?.uploaded_at, loadProof, { immediate: true });
onBeforeUnmount(revoke);

/* ---------- Salin ---------- */
async function copy(value: string, label: string) {
  try {
    await navigator.clipboard.writeText(value);
    toast.push(`${label} disalin.`, 'success');
  } catch {
    toast.push('Gagal menyalin.', 'error');
  }
}

/* ---------- Terima / Tolak ---------- */
const approveOpen = ref(false);
const rejectOpen = ref(false);
const rejectNote = ref('');
const submitting = ref(false);
const QUICK_REASONS = [
  'Dana belum masuk ke rekening/QRIS toko.',
  'Nominal transfer tidak sesuai (cek 3 digit terakhir).',
  'Bukti tidak terbaca — mohon unggah ulang yang jelas.',
];

async function verify(decision: 'approve' | 'reject') {
  submitting.value = true;
  try {
    const { data } = await apiPost<AdminOrder>(`/admin/orders/${props.order.id}/payment/verify`, {
      decision,
      note: decision === 'reject' ? rejectNote.value.trim() : null,
    });
    emit('updated', data);
    toast.push(decision === 'approve' ? 'Pembayaran diterima — pesanan Dibayar.' : 'Bukti ditolak, pelanggan diminta unggah ulang.', 'success');
    approveOpen.value = false;
    rejectOpen.value = false;
    rejectNote.value = '';
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menyimpan verifikasi.', 'error');
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <section v-if="payment?.payment_code" class="card p-5" aria-label="Verifikasi pembayaran">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 class="section-title">Verifikasi Pembayaran</h2>
      <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusMeta.cls">{{ statusMeta.label }}</span>
    </div>

    <div class="mt-4 grid gap-5 md:grid-cols-[1fr_minmax(0,280px)]">
      <!-- Data pencocokan -->
      <div class="space-y-3 text-sm">
        <div class="rounded-xl border border-line bg-paper p-4">
          <p class="text-xs text-muted">Nominal yang harus masuk</p>
          <div class="mt-1 flex flex-wrap items-center gap-2">
            <p class="text-2xl font-bold text-ink tabular-nums">{{ formatRupiah(payment.amount ?? order.total) }}</p>
            <button type="button" class="btn btn-ghost btn-sm" @click="copy(String(payment.amount ?? order.total), 'Nominal')">
              <AppIcon name="copy" :size="14" /> Salin
            </button>
          </div>
          <p class="mt-1 text-xs text-muted">
            Total pesanan {{ formatRupiah(order.total) }} + kode unik <b class="text-ink">{{ uniqueCode }}</b>
          </p>
        </div>

        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
          <dt class="text-muted">Metode</dt>
          <dd class="font-medium text-ink">{{ PAYMENT_LABELS[payment.method] ?? payment.method }}</dd>
          <dt class="text-muted">Kode bayar</dt>
          <dd class="flex items-center gap-2 font-mono font-semibold tracking-wider text-ink">
            {{ payment.payment_code }}
            <button type="button" class="btn btn-ghost btn-sm !px-1.5" aria-label="Salin kode pembayaran" @click="copy(payment.payment_code ?? '', 'Kode pembayaran')">
              <AppIcon name="copy" :size="14" />
            </button>
          </dd>
          <template v-if="payment.proof">
            <dt class="text-muted">Pengirim</dt>
            <dd class="text-ink">{{ payment.proof.sender_name || '—' }}</dd>
            <dt class="text-muted">Bukti dikirim</dt>
            <dd class="text-ink">{{ payment.proof.uploaded_at ? formatDateTime(payment.proof.uploaded_at) : '—' }}</dd>
          </template>
          <template v-if="awaiting && order.expires_at">
            <dt class="text-muted">Batas bayar</dt>
            <dd class="text-ink">{{ formatDateTime(order.expires_at) }}</dd>
          </template>
          <template v-if="payment.verified_at">
            <dt class="text-muted">Diverifikasi</dt>
            <dd class="text-ink">{{ formatDateTime(payment.verified_at) }}<span v-if="payment.verified_by"> · {{ payment.verified_by }}</span></dd>
          </template>
          <template v-if="payment.verification_note">
            <dt class="text-muted">Catatan</dt>
            <dd class="text-ink">{{ payment.verification_note }}</dd>
          </template>
        </dl>

        <p v-if="awaiting" class="rounded-lg bg-brand-yellow/30 p-3 text-xs leading-relaxed text-ink">
          Cek mutasi BCA / riwayat QRIS: cari nominal <b>{{ formatRupiah(payment.amount ?? order.total) }}</b>
          (3 digit terakhir <b>{{ uniqueCode }}</b>) atau berita <b>{{ payment.payment_code }}</b>.
          Terima hanya bila dana benar-benar sudah masuk.
        </p>

        <div v-if="awaiting && canVerify" class="flex flex-wrap gap-2 pt-1">
          <button type="button" class="btn btn-primary" :disabled="submitting" @click="approveOpen = true">
            <AppIcon name="check" :size="16" /> Dana masuk — Terima
          </button>
          <button
            v-if="status !== 'rejected'"
            type="button"
            class="btn btn-outline !text-bad"
            :disabled="submitting"
            @click="rejectOpen = true"
          >Tolak bukti</button>
        </div>
        <p v-else-if="awaiting" class="text-xs text-muted">Hanya Super Admin / Admin Toko yang dapat memverifikasi pembayaran.</p>
      </div>

      <!-- Bukti -->
      <div>
        <p class="mb-2 text-xs font-semibold tracking-wide text-muted uppercase">Bukti pembayaran</p>
        <div v-if="!payment.proof" class="flex h-48 flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-line bg-paper text-center text-xs text-muted">
          <AppIcon name="receipt" :size="22" />
          Pelanggan belum mengunggah bukti.
        </div>
        <div v-else-if="proofLoading" class="h-48 animate-pulse rounded-xl bg-line" />
        <p v-else-if="proofError" class="rounded-xl bg-bad/10 p-3 text-xs text-bad">{{ proofError }}</p>
        <template v-else-if="proofUrl">
          <a v-if="proofIsPdf" :href="proofUrl" target="_blank" rel="noopener" class="btn btn-outline w-full justify-center">
            <AppIcon name="document" :size="16" /> Buka bukti (PDF)
          </a>
          <button v-else type="button" class="block w-full overflow-hidden rounded-xl border border-line bg-white" @click="zoom = true">
            <img :src="proofUrl" alt="Bukti pembayaran" class="max-h-80 w-full object-contain" />
            <span class="block border-t border-line py-1.5 text-center text-xs text-muted">Klik untuk memperbesar</span>
          </button>
        </template>
      </div>
    </div>

    <!-- Konfirmasi terima -->
    <UiModal :open="approveOpen" title="Terima pembayaran?" size="sm" @close="approveOpen = false">
      <p class="text-sm text-ink">
        Pastikan <b>{{ formatRupiah(payment.amount ?? order.total) }}</b> sudah masuk ke rekening/QRIS toko.
        Pesanan <b>{{ order.order_number }}</b> akan berstatus <b>Dibayar</b> dan siap diproses.
      </p>
      <template #footer>
        <button type="button" class="btn btn-outline" @click="approveOpen = false">Batal</button>
        <button type="button" class="btn btn-primary" :disabled="submitting" @click="verify('approve')">
          {{ submitting ? 'Menyimpan…' : 'Ya, dana sudah masuk' }}
        </button>
      </template>
    </UiModal>

    <!-- Tolak -->
    <UiModal :open="rejectOpen" title="Tolak bukti pembayaran" size="sm" @close="rejectOpen = false">
      <p class="text-sm text-muted">Alasan akan tampil di halaman pembayaran pelanggan. Pelanggan bisa mengunggah ulang.</p>
      <div class="mt-3 flex flex-wrap gap-1.5">
        <button v-for="r in QUICK_REASONS" :key="r" type="button" class="rounded-full border border-line px-2.5 py-1 text-xs text-ink hover:border-teal" @click="rejectNote = r">{{ r }}</button>
      </div>
      <textarea v-model="rejectNote" rows="3" maxlength="500" class="input mt-3 w-full" placeholder="Tulis alasan penolakan…" />
      <template #footer>
        <button type="button" class="btn btn-outline" @click="rejectOpen = false">Batal</button>
        <button type="button" class="btn btn-danger" :disabled="submitting || !rejectNote.trim()" @click="verify('reject')">
          {{ submitting ? 'Menyimpan…' : 'Tolak bukti' }}
        </button>
      </template>
    </UiModal>

    <!-- Zoom bukti -->
    <UiModal :open="zoom" title="Bukti pembayaran" size="lg" @close="zoom = false">
      <img v-if="proofUrl" :src="proofUrl" alt="Bukti pembayaran" class="mx-auto max-h-[70vh] object-contain" />
    </UiModal>
  </section>
</template>
