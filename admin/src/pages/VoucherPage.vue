<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';

import type { AdminVoucher, VoucherInput } from '@/api/admin-types';
import type { Meta, VoucherType } from '@cbm/shared';
import { ApiError, apiDelete, apiGet, apiPost, apiPut } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import PaginationNav from '@/components/ui/PaginationNav.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { useAuthStore } from '@/stores/auth';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { canDelete } from '@/utils/rbac';
import { formatDate, formatDateTime, formatRupiah } from '@cbm/shared';

const toast = useToastStore();
const confirm = useConfirmStore();
const auth = useAuthStore();

const mayDelete = computed(() => canDelete(auth.user?.role));

/* ---------- Daftar voucher ---------- */

const vouchers = ref<AdminVoucher[]>([]);
const meta = ref<Meta | null>(null);
const page = ref(1);
const loading = ref(true);

const TYPE_LABELS: Record<VoucherType, string> = {
  persen: 'Persen',
  nominal: 'Nominal',
  gratis_ongkir: 'Gratis Ongkir',
};

let listSeq = 0;

async function load() {
  const seq = ++listSeq;
  loading.value = true;
  try {
    const response = await apiGet<AdminVoucher[]>('/admin/vouchers', { page: page.value });
    if (seq !== listSeq) return;
    vouchers.value = response.data;
    meta.value = response.meta ?? null;
  } catch (error) {
    if (seq !== listSeq) return;
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat voucher.', 'error');
  } finally {
    if (seq === listSeq) loading.value = false;
  }
}

function changePage(next: number) {
  page.value = next;
  load();
}

function valueText(voucher: AdminVoucher): string {
  if (voucher.type === 'persen') return `${voucher.value}%`;
  if (voucher.type === 'nominal') return formatRupiah(voucher.value);
  return '—';
}

function quotaText(voucher: AdminVoucher): string {
  if (voucher.usage_limit != null) return `${voucher.used_count ?? 0}/${voucher.usage_limit}`;
  if (voucher.used_count != null) return String(voucher.used_count);
  return '—';
}

function periodText(voucher: AdminVoucher): string {
  if (!voucher.starts_at && !voucher.ends_at) return '—';
  const start = voucher.starts_at ? formatDate(voucher.starts_at) : '…';
  const end = voucher.ends_at ? formatDate(voucher.ends_at) : '…';
  return `${start} – ${end}`;
}

/* ---------- Form tambah / edit ---------- */

interface VoucherForm {
  code: string;
  type: VoucherType;
  value: string;
  min_spend: string;
  max_discount: string;
  usage_limit: string;
  usage_per_user: string;
  starts_at: string;
  ends_at: string;
  is_active: boolean;
}

const TYPE_OPTIONS: { value: VoucherType; label: string }[] = [
  { value: 'persen', label: 'Persen (%)' },
  { value: 'nominal', label: 'Nominal (Rp)' },
  { value: 'gratis_ongkir', label: 'Gratis Ongkir' },
];

function emptyForm(): VoucherForm {
  return {
    code: '',
    type: 'persen',
    value: '',
    min_spend: '0',
    max_discount: '',
    usage_limit: '',
    usage_per_user: '',
    starts_at: '',
    ends_at: '',
    is_active: true,
  };
}

const form = reactive<VoucherForm>(emptyForm());
const formErrors = ref<Record<string, string>>({});
const modalOpen = ref(false);
const saving = ref(false);
const editingId = ref<number | null>(null);

const modalTitle = computed(() => (editingId.value === null ? 'Tambah Voucher' : 'Edit Voucher'));

/**
 * ISO dari backend → nilai datetime-local dalam zona WIB (sesuai format
 * tampilan shared), agar jam yang diketik admin tidak bergeser saat diedit.
 */
function toDateTimeLocal(iso: string | null): string {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(date);
  const get = (type: Intl.DateTimeFormatPartTypes) =>
    parts.find((part) => part.type === type)?.value ?? '';
  return `${get('year')}-${get('month')}-${get('day')}T${get('hour')}:${get('minute')}`;
}

function onCodeInput(event: Event) {
  const target = event.target as HTMLInputElement;
  form.code = target.value.replace(/\s+/g, '').toUpperCase();
}

/**
 * Nilai datetime-local (jam lokal yang diketik admin, dibaca sebagai WIB agar
 * konsisten dengan format tampilan shared) → ISO untuk backend.
 */
function localToIso(value: string): string | null {
  if (!value) return null;
  const withSeconds = value.length === 16 ? `${value}:00` : value;
  const parsed = new Date(`${withSeconds}+07:00`);
  return Number.isNaN(parsed.getTime()) ? null : parsed.toISOString();
}

function openCreate() {
  editingId.value = null;
  Object.assign(form, emptyForm());
  formErrors.value = {};
  modalOpen.value = true;
}

function openEdit(voucher: AdminVoucher) {
  editingId.value = voucher.id;
  Object.assign(form, {
    code: voucher.code,
    type: voucher.type,
    value: String(voucher.value),
    min_spend: String(voucher.min_spend),
    max_discount: voucher.max_discount == null ? '' : String(voucher.max_discount),
    usage_limit: voucher.usage_limit == null ? '' : String(voucher.usage_limit),
    usage_per_user: voucher.usage_per_user == null ? '' : String(voucher.usage_per_user),
    starts_at: toDateTimeLocal(voucher.starts_at),
    ends_at: toDateTimeLocal(voucher.ends_at),
    is_active: voucher.is_active,
  });
  formErrors.value = {};
  modalOpen.value = true;
}

function validate(): Record<string, string> {
  const errors: Record<string, string> = {};

  if (!form.code.trim()) errors.code = 'Kode wajib diisi.';

  const value = form.value.trim() === '' ? NaN : Number(form.value);
  if (Number.isNaN(value)) errors.value = 'Nilai wajib diisi.';
  else if (value <= 0) errors.value = 'Nilai harus lebih dari 0.';
  else if (form.type === 'persen' && value > 100) errors.value = 'Nilai persen maksimal 100.';

  const minSpend = form.min_spend.trim() === '' ? NaN : Number(form.min_spend);
  if (Number.isNaN(minSpend)) errors.min_spend = 'Min. belanja wajib diisi.';
  else if (minSpend < 0) errors.min_spend = 'Min. belanja tidak boleh negatif.';

  if (form.max_discount.trim() !== '') {
    const max = Number(form.max_discount);
    if (Number.isNaN(max) || max < 0) errors.max_discount = 'Maks. diskon tidak boleh negatif.';
  }

  if (form.usage_limit.trim() !== '') {
    const limit = Number(form.usage_limit);
    if (Number.isNaN(limit) || limit < 1) errors.usage_limit = 'Kuota minimal 1.';
  }

  if (form.usage_per_user.trim() !== '') {
    const perUser = Number(form.usage_per_user);
    if (Number.isNaN(perUser) || perUser < 1) errors.usage_per_user = 'Minimal 1 per pelanggan.';
  }

  if (!!form.starts_at !== !!form.ends_at) {
    if (!form.starts_at) errors.starts_at = 'Isi bersama tanggal selesai.';
    else errors.ends_at = 'Isi bersama tanggal mulai.';
  } else if (form.starts_at && form.ends_at && form.starts_at >= form.ends_at) {
    errors.ends_at = 'Tanggal selesai harus setelah tanggal mulai.';
  }

  return errors;
}

function buildPayload(): VoucherInput {
  const numberOr = (raw: string): number | null => (raw.trim() === '' ? null : Number(raw));
  return {
    code: form.code.trim().toUpperCase(),
    type: form.type,
    value: Number(form.value),
    min_spend: Number(form.min_spend),
    max_discount: numberOr(form.max_discount),
    usage_limit: numberOr(form.usage_limit),
    usage_per_user: numberOr(form.usage_per_user),
    starts_at: localToIso(form.starts_at),
    ends_at: localToIso(form.ends_at),
    is_active: form.is_active,
  };
}

async function save() {
  formErrors.value = validate();
  if (Object.keys(formErrors.value).length > 0) return;

  saving.value = true;
  try {
    const payload = buildPayload();
    if (editingId.value === null) {
      await apiPost<AdminVoucher>('/admin/vouchers', payload);
    } else {
      await apiPut<AdminVoucher>(`/admin/vouchers/${editingId.value}`, payload);
    }
    toast.push('Voucher berhasil disimpan', 'success');
    modalOpen.value = false;
    await load();
  } catch (error) {
    if (error instanceof ApiError && error.status === 422) {
      formErrors.value = error.fieldErrors;
    } else {
      toast.push(error instanceof ApiError ? error.message : 'Gagal menyimpan voucher.', 'error');
    }
  } finally {
    saving.value = false;
  }
}

async function removeVoucher(voucher: AdminVoucher) {
  if (!mayDelete.value) return;
  const approved = await confirm.ask({
    title: 'Hapus voucher?',
    message: `Voucher ${voucher.code} akan dihapus permanen.`,
    danger: true,
  });
  if (!approved) return;
  try {
    await apiDelete(`/admin/vouchers/${voucher.id}`);
    toast.push('Voucher berhasil dihapus', 'success');
    if (vouchers.value.length === 1 && page.value > 1) page.value -= 1;
    await load();
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal menghapus voucher.', 'error');
  }
}

/* ---------- Laporan pemakaian ---------- */

type UsageRow = Record<string, unknown>;

const USAGE_LABELS: Record<string, string> = {
  order_number: 'Pesanan',
  user: 'Pelanggan',
  user_name: 'Pelanggan',
  customer: 'Pelanggan',
  discount: 'Potongan',
  amount: 'Potongan',
  used_at: 'Dipakai Pada',
  date: 'Tanggal',
  order_id: 'ID Pesanan',
};

const MONEY_KEY = /discount|amount|value|total/;

function humanize(key: string): string {
  return key
    .replace(/_/g, ' ')
    .split(' ')
    .map((word) => (word ? word.charAt(0).toUpperCase() + word.slice(1) : word))
    .join(' ');
}

function usageCell(row: UsageRow, key: string): string {
  const value = row[key];
  if (value === null || value === undefined || value === '') return '—';
  if (key.endsWith('_at') && typeof value === 'string') {
    const time = new Date(value).getTime();
    return Number.isNaN(time) ? value : formatDateTime(value);
  }
  if (MONEY_KEY.test(key) && (typeof value === 'number' || typeof value === 'string')) {
    const amount = Number(value);
    if (!Number.isNaN(amount)) return formatRupiah(amount);
  }
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
}

const usageOpen = ref(false);
const usageLoading = ref(false);
const usageVoucher = ref<AdminVoucher | null>(null);
const usageKeys = ref<string[]>([]);
const usageRows = ref<UsageRow[]>([]);
const usagePage = ref(1);
const usageMeta = ref<Meta | null>(null);
/** 'ok' = tabel generik, 'empty' = data kosong, 'invalid' = bukan array objek. */
const usageState = ref<'ok' | 'empty' | 'invalid'>('ok');
let usageSeq = 0;

async function loadUsage() {
  const voucher = usageVoucher.value;
  if (!voucher) return;
  const seq = ++usageSeq;
  usageLoading.value = true;
  try {
    const { data, meta } = await apiGet<unknown>(`/admin/vouchers/${voucher.id}/usage`, {
      page: usagePage.value,
    });
    if (seq !== usageSeq) return;
    if (!Array.isArray(data)) {
      usageState.value = 'invalid';
      return;
    }
    const list: unknown[] = data;
    if (list.length === 0) {
      usageState.value = 'empty';
      return;
    }
    const first = list[0];
    if (typeof first !== 'object' || first === null) {
      usageState.value = 'invalid';
      return;
    }
    usageKeys.value = Object.keys(first);
    usageRows.value = list.filter(
      (item): item is UsageRow => typeof item === 'object' && item !== null,
    );
    usageMeta.value = meta ?? null;
  } catch (error) {
    if (seq !== usageSeq) return;
    usageState.value = 'invalid';
    toast.push(error instanceof ApiError ? error.message : 'Gagal memuat laporan pemakaian.', 'error');
  } finally {
    if (seq === usageSeq) usageLoading.value = false;
  }
}

function openUsage(voucher: AdminVoucher) {
  usageVoucher.value = voucher;
  usageOpen.value = true;
  usageState.value = 'ok';
  usageKeys.value = [];
  usageRows.value = [];
  usagePage.value = 1;
  usageMeta.value = null;
  loadUsage();
}

function changeUsagePage(next: number) {
  usagePage.value = next;
  loadUsage();
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader title="Voucher" subtitle="Kelola diskon dan promosi toko">
      <template #actions>
        <button type="button" class="btn btn-primary" @click="openCreate">
          <AppIcon name="plus" :size="16" />
          Tambah Voucher
        </button>
      </template>
    </PageHeader>

    <div class="card">
      <SkeletonRows v-if="loading" :rows="5" :cols="9" />
      <EmptyState
        v-else-if="vouchers.length === 0"
        icon="percent"
        title="Belum ada voucher"
        message="Buat voucher pertama untuk mulai memberi diskon kepada pelanggan."
      >
        <template #action>
          <button type="button" class="btn btn-primary" @click="openCreate">
            <AppIcon name="plus" :size="16" />
            Tambah Voucher
          </button>
        </template>
      </EmptyState>
      <template v-else>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th class="th">Kode</th>
                <th class="th">Jenis</th>
                <th class="th text-right">Nilai</th>
                <th class="th text-right">Min. Belanja</th>
                <th class="th text-right">Maks. Diskon</th>
                <th class="th">Kuota</th>
                <th class="th">Periode</th>
                <th class="th">Status</th>
                <th class="th text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="voucher in vouchers" :key="voucher.id">
                <td class="td font-mono font-semibold text-ink">{{ voucher.code }}</td>
                <td class="td whitespace-nowrap">{{ TYPE_LABELS[voucher.type] }}</td>
                <td class="td whitespace-nowrap text-right">{{ valueText(voucher) }}</td>
                <td class="td whitespace-nowrap text-right">
                  {{ formatRupiah(voucher.min_spend) }}
                </td>
                <td class="td whitespace-nowrap text-right">
                  {{ voucher.max_discount == null ? '—' : formatRupiah(voucher.max_discount) }}
                </td>
                <td class="td whitespace-nowrap">{{ quotaText(voucher) }}</td>
                <td class="td whitespace-nowrap">{{ periodText(voucher) }}</td>
                <td class="td">
                  <span
                    class="badge"
                    :class="
                      voucher.is_active ? 'bg-ok/12 text-[#277a53]' : 'bg-paper text-muted'
                    "
                  >
                    {{ voucher.is_active ? 'Aktif' : 'Nonaktif' }}
                  </span>
                </td>
                <td class="td text-right">
                  <div class="flex flex-wrap items-center justify-end gap-1">
                    <button
                      type="button"
                      class="btn btn-ghost btn-sm"
                      title="Edit voucher"
                      @click="openEdit(voucher)"
                    >
                      <AppIcon name="pencil" :size="14" />
                      Edit
                    </button>
                    <button
                      type="button"
                      class="btn btn-ghost btn-sm"
                      title="Laporan pemakaian"
                      @click="openUsage(voucher)"
                    >
                      <AppIcon name="eye" :size="14" />
                      Laporan Pemakaian
                    </button>
                    <button
                      v-if="mayDelete"
                      type="button"
                      class="btn btn-ghost btn-sm text-bad hover:text-bad"
                      title="Hapus voucher"
                      @click="removeVoucher(voucher)"
                    >
                      <AppIcon name="trash" :size="14" />
                      Hapus
                    </button>
                  </div>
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

    <UiModal :open="modalOpen" :title="modalTitle" size="lg" @close="modalOpen = false">
      <form id="voucher-form" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="save">
        <div class="sm:col-span-2">
          <FormField label="Kode" required :error="formErrors.code" hint="Tanpa spasi, otomatis huruf besar.">
            <input
              :value="form.code"
              type="text"
              class="input font-mono uppercase"
              :class="{ 'input-err': formErrors.code }"
              placeholder="DISKON10"
              autocomplete="off"
              @input="onCodeInput"
            />
          </FormField>
        </div>

        <FormField label="Jenis" required :error="formErrors.type">
          <select v-model="form.type" class="select" :class="{ 'select-err': formErrors.type }">
            <option v-for="option in TYPE_OPTIONS" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </FormField>

        <FormField
          label="Nilai"
          required
          :error="formErrors.value"
          :hint="form.type === 'persen' ? 'Persen 1-100, nominal dalam rupiah.' : undefined"
        >
          <input
            v-model="form.value"
            type="number"
            min="0"
            step="any"
            class="input"
            :class="{ 'input-err': formErrors.value }"
            placeholder="10"
          />
        </FormField>

        <FormField label="Min. Belanja" required :error="formErrors.min_spend">
          <input
            v-model="form.min_spend"
            type="number"
            min="0"
            step="1"
            class="input"
            :class="{ 'input-err': formErrors.min_spend }"
            placeholder="0"
          />
        </FormField>

        <FormField label="Maks. Diskon" :error="formErrors.max_discount" hint="Kosong = tanpa batas.">
          <input
            v-model="form.max_discount"
            type="number"
            min="0"
            step="1"
            class="input"
            :class="{ 'input-err': formErrors.max_discount }"
            placeholder="50000"
          />
        </FormField>

        <FormField label="Kuota Pemakaian" :error="formErrors.usage_limit" hint="Total pemakaian semua pelanggan.">
          <input
            v-model="form.usage_limit"
            type="number"
            min="1"
            step="1"
            class="input"
            :class="{ 'input-err': formErrors.usage_limit }"
            placeholder="100"
          />
        </FormField>

        <FormField label="Pemakaian per Pelanggan" :error="formErrors.usage_per_user">
          <input
            v-model="form.usage_per_user"
            type="number"
            min="1"
            step="1"
            class="input"
            :class="{ 'input-err': formErrors.usage_per_user }"
            placeholder="1"
          />
        </FormField>

        <FormField label="Berlaku Mulai" :error="formErrors.starts_at">
          <input
            v-model="form.starts_at"
            type="datetime-local"
            class="input"
            :class="{ 'input-err': formErrors.starts_at }"
          />
        </FormField>

        <FormField label="Berlaku Sampai" :error="formErrors.ends_at">
          <input
            v-model="form.ends_at"
            type="datetime-local"
            class="input"
            :class="{ 'input-err': formErrors.ends_at }"
          />
        </FormField>

        <div class="flex items-center gap-2 sm:col-span-2">
          <input
            id="voucher-active"
            v-model="form.is_active"
            type="checkbox"
            class="h-4 w-4 accent-teal"
          />
          <label for="voucher-active" class="text-sm text-ink">Voucher aktif</label>
        </div>
      </form>

      <template #footer>
        <button type="button" class="btn btn-outline" :disabled="saving" @click="modalOpen = false">
          Batal
        </button>
        <button
          type="submit"
          form="voucher-form"
          class="btn btn-primary"
          :disabled="saving"
        >
          <AppIcon v-if="saving" name="refresh" :size="16" class="animate-spin" />
          {{ saving ? 'Menyimpan…' : 'Simpan' }}
        </button>
      </template>
    </UiModal>

    <UiModal
      :open="usageOpen"
      title="Laporan Pemakaian"
      size="lg"
      @close="usageOpen = false"
    >
      <p v-if="usageVoucher" class="mb-3 text-sm text-muted">
        Voucher <span class="font-mono font-semibold text-ink">{{ usageVoucher.code }}</span>
      </p>

      <div v-if="usageLoading" class="card">
        <SkeletonRows :rows="4" :cols="4" />
      </div>

      <EmptyState
        v-else-if="usageState === 'empty'"
        icon="receipt"
        title="Belum ada pemakaian"
        message="Voucher ini belum pernah dipakai dalam transaksi."
      />

      <EmptyState
        v-else-if="usageState === 'invalid'"
        icon="alert"
        title="Laporan tidak tersedia"
        message="Data pemakaian voucher tidak dapat ditampilkan."
      />

      <div v-else class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th v-for="key in usageKeys" :key="key" class="th">
                {{ USAGE_LABELS[key] ?? humanize(key) }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in usageRows" :key="index">
              <td v-for="key in usageKeys" :key="key" class="td">{{ usageCell(row, key) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <PaginationNav
        v-if="usageMeta"
        :page="usagePage"
        :last-page="usageMeta?.last_page ?? 1"
        :total="usageMeta?.total"
        :per-page="usageMeta?.per_page"
        @change="changeUsagePage"
      />

      <template #footer>
        <button type="button" class="btn btn-outline" @click="usageOpen = false">Tutup</button>
      </template>
    </UiModal>
  </div>
</template>
