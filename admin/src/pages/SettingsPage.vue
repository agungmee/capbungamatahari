<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';

import type { AdminSettings, BiteshipCourier, ShippingOriginStatus } from '@/api/admin-types';
import { ApiError, apiGet, apiPatch, apiUpload, assetUrl } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import FormField from '@/components/ui/FormField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonRows from '@/components/ui/SkeletonRows.vue';
import { useConfirmStore } from '@/stores/confirm';
import { useToastStore } from '@/stores/toast';
import { formatRupiah, isValidPhone } from '@cbm/shared';

const toast = useToastStore();
const confirm = useConfirmStore();

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

interface CourierForm {
  courier: string;
  service: string;
  is_active: boolean;
}

interface SettingsForm {
  store_name: string;
  store_email: string;
  store_phone: string;
  store_address: string;
  store_district: string;
  store_city: string;
  store_province: string;
  store_postal_code: string;
  store_latitude: string;
  store_longitude: string;
  store_logo_url: string;
  store_favicon_url: string;
  whatsapp_number: string;
  // Pembayaran manual: rekening BCA + QRIS statis
  bank_name: string;
  bank_account_number: string;
  bank_account_name: string;
  qris_image: string;
  qris_merchant_name: string;
  couriers: CourierForm[];
}

function emptyForm(): SettingsForm {
  return {
    store_name: '',
    store_email: '',
    store_phone: '',
    store_address: '',
    store_district: '',
    store_city: '',
    store_province: '',
    store_postal_code: '',
    store_latitude: '',
    store_longitude: '',
    store_logo_url: '',
    store_favicon_url: '',
    whatsapp_number: '',
    bank_name: 'BCA',
    bank_account_number: '',
    bank_account_name: '',
    qris_image: '',
    qris_merchant_name: '',
    couriers: [],
  };
}

const form = reactive<SettingsForm>(emptyForm());

const loading = ref(true);
const saving = ref(false);
const loadError = ref('');
const errors = reactive<Record<string, string>>({});
const courierErrors = reactive<Record<number, Record<string, string>>>({});

function applySettings(settings: AdminSettings): void {
  Object.assign(form, {
    store_name: settings.store_name ?? '',
    store_email: settings.store_email ?? '',
    store_phone: settings.store_phone ?? '',
    store_address: settings.store_address ?? '',
    store_district: settings.store_district ?? '',
    store_city: settings.store_city ?? '',
    store_province: settings.store_province ?? '',
    store_postal_code: settings.store_postal_code ?? '',
    store_latitude: settings.store_latitude != null ? String(settings.store_latitude) : '',
    store_longitude: settings.store_longitude != null ? String(settings.store_longitude) : '',
    store_logo_url: settings.store_logo_url ?? '',
    store_favicon_url: settings.store_favicon_url ?? '',
    whatsapp_number: settings.whatsapp_number ?? '',
    bank_name: settings.bank_accounts?.[0]?.bank ?? 'BCA',
    bank_account_number: settings.bank_accounts?.[0]?.account_number ?? '',
    bank_account_name: settings.bank_accounts?.[0]?.account_name ?? '',
    qris_image: settings.qris_image ?? '',
    qris_merchant_name: settings.qris_merchant_name ?? '',
    couriers: (settings.couriers ?? []).map((row) => ({
      courier: row.courier ?? '',
      service: row.service ?? '',
      is_active: row.is_active !== false,
    })),
  });
}

function clearErrors(): void {
  for (const key of Object.keys(errors)) delete errors[key];
  for (const key of Object.keys(courierErrors)) delete courierErrors[Number(key)];
}

function validate(): boolean {
  clearErrors();

  if (!form.store_name.trim()) errors.store_name = 'Nama toko wajib diisi.';
  if (!form.store_email.trim()) errors.store_email = 'Email toko wajib diisi.';
  else if (!EMAIL_RE.test(form.store_email.trim())) errors.store_email = 'Format email tidak valid.';
  if (form.whatsapp_number.trim() && !isValidPhone(form.whatsapp_number)) {
    errors.whatsapp_number = 'Format nomor 08… atau +62…';
  }
  const accountDigits = form.bank_account_number.replace(/\s/g, '');
  if (accountDigits && !/^[0-9]{6,20}$/.test(accountDigits)) {
    errors.bank_account_number = 'Nomor rekening hanya angka (6–20 digit).';
  }
  if (accountDigits && !form.bank_account_name.trim()) {
    errors.bank_account_name = 'Nama pemilik rekening wajib diisi.';
  }

  form.couriers.forEach((row, index) => {
    const filled = row.courier.trim() || row.service.trim();
    if (!filled) return;
    const rowErr: Record<string, string> = {};
    if (!row.courier.trim()) rowErr.courier = 'Nama kurir wajib diisi.';
    if (!row.service.trim()) rowErr.service = 'Layanan wajib diisi.';
    if (Object.keys(rowErr).length > 0) courierErrors[index] = rowErr;
  });

  return (
    Object.keys(errors).length === 0 && Object.keys(courierErrors).length === 0
  );
}

function buildPayload(): AdminSettings {
  return {
    store_name: form.store_name.trim(),
    store_email: form.store_email.trim(),
    store_phone: form.store_phone.trim(),
    store_address: form.store_address.trim(),
    store_district: form.store_district.trim() || null,
    store_city: form.store_city.trim() || null,
    store_province: form.store_province.trim() || null,
    store_postal_code: form.store_postal_code.trim() || null,
    store_latitude: form.store_latitude.trim() ? Number(form.store_latitude) : null,
    store_longitude: form.store_longitude.trim() ? Number(form.store_longitude) : null,
    store_logo_url: form.store_logo_url || null,
    store_favicon_url: form.store_favicon_url || null,
    whatsapp_number: form.whatsapp_number.trim(),
    bank_accounts: form.bank_account_number.trim()
      ? [{
          bank: form.bank_name.trim() || 'BCA',
          account_number: form.bank_account_number.replace(/\s/g, ''),
          account_name: form.bank_account_name.trim(),
        }]
      : undefined,
    qris_merchant_name: form.qris_merchant_name.trim() || null,
    couriers: form.couriers
      .filter((row) => row.courier.trim() || row.service.trim())
      .map((row) => ({
        courier: row.courier.trim(),
        service: row.service.trim(),
        is_active: row.is_active,
      })),
  };
}

/* ---------- Upload gambar QRIS ---------- */
const uploadingQris = ref(false);

async function pickQrisFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file) return;
  uploadingQris.value = true;
  try {
    const data = new FormData();
    data.append('file', file);
    const res = await apiUpload<{ qris_image: string }>('/admin/settings/qris', data);
    if (res.data?.qris_image) {
      form.qris_image = res.data.qris_image;
      toast.push('Gambar QRIS diperbarui — langsung tampil di halaman pembayaran.', 'success');
    }
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal mengunggah QRIS.', 'error');
  } finally {
    uploadingQris.value = false;
  }
}

const originStatus = ref<ShippingOriginStatus | null>(null);

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await apiGet<AdminSettings>('/admin/settings');
    applySettings(data);
    originStatus.value = data.shipping_origin ?? null;
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Gagal memuat pengaturan.';
    toast.push(loadError.value, 'error');
  } finally {
    loading.value = false;
  }
}

async function save(): Promise<void> {
  if (!validate()) return;
  saving.value = true;
  try {
    const { data } = await apiPatch<AdminSettings>('/admin/settings', buildPayload());
    if (data) {
      applySettings(data);
      originStatus.value = data.shipping_origin ?? null;
    }
    toast.push('Pengaturan disimpan', 'success');
  } catch (error) {
    if (error instanceof ApiError && error.status === 422) {
      let unmapped = false;
      for (const [key, message] of Object.entries(error.fieldErrors)) {
        const rowMatch = /^couriers\.(\d+)\.(.+)$/.exec(key);
        if (rowMatch) {
          const target = courierErrors;
          const index = Number(rowMatch[1]);
          target[index] = { ...(target[index] ?? {}), [rowMatch[3]]: message };
          continue;
        }
        if (key in form) errors[key] = message;
        else unmapped = true;
      }
      if (unmapped) toast.push(error.message, 'error');
    } else {
      toast.push(error instanceof ApiError ? error.message : 'Gagal menyimpan pengaturan.', 'error');
    }
  } finally {
    saving.value = false;
  }
}

async function reload(): Promise<void> {
  const approved = await confirm.ask({
    title: 'Muat ulang pengaturan?',
    message: 'Perubahan yang belum disimpan akan hilang.',
  });
  if (!approved) return;
  clearErrors();
  await load();
}

function removeCourierRow(index: number): void {
  form.couriers.splice(index, 1);
  delete courierErrors[index];
}

function addFromBiteship(courierCode: string, service: string): void {
  const duplikat = form.couriers.some(
    (row) => row.courier === courierCode && row.service === service,
  );
  if (duplikat) {
    toast.push(`${courierCode} ${service} sudah ada di daftar.`, 'info');
    return;
  }
  form.couriers.push({ courier: courierCode, service, is_active: true });
  toast.push(`${courierCode} ${service} ditambahkan — isi biaya & estimasi.`, 'success');
}

/* ---------- Ekspedisi dari Biteship (bukan hardcode) ---------- */
const biteshipList = ref<BiteshipCourier[]>([]);
const biteshipLoading = ref(false);
const biteshipError = ref('');
const pickerOpen = ref(false);

async function loadBiteship(): Promise<void> {
  biteshipLoading.value = true;
  biteshipError.value = '';
  try {
    const { data } = await apiGet<{ couriers: BiteshipCourier[] }>('/admin/biteship/couriers');
    biteshipList.value = data?.couriers ?? [];
  } catch (error) {
    biteshipError.value = error instanceof ApiError ? error.message : 'Gagal memuat daftar Biteship.';
  } finally {
    biteshipLoading.value = false;
  }
}

function togglePicker(): void {
  pickerOpen.value = !pickerOpen.value;
  if (pickerOpen.value && biteshipList.value.length === 0 && !biteshipLoading.value) {
    void loadBiteship();
  }
}

/* ---------- Upload logo & favicon ---------- */
const uploadingBrand = ref<'logo' | 'favicon' | null>(null);

async function pickBrandFile(type: 'logo' | 'favicon', event: Event): Promise<void> {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file) return;

  uploadingBrand.value = type;
  try {
    const data = new FormData();
    data.append('type', type);
    data.append('file', file);
    const res = await apiUpload<{ [key: string]: string }>(`/admin/settings/brand`, data);
    const url = res.data?.[type === 'logo' ? 'store_logo_url' : 'store_favicon_url'];
    if (url) {
      if (type === 'logo') form.store_logo_url = url;
      else form.store_favicon_url = url;
      toast.push(type === 'logo' ? 'Logo diunggah. Klik Simpan untuk menerapkan.' : 'Favicon diunggah. Klik Simpan untuk menerapkan.', 'success');
    }
  } catch (error) {
    toast.push(error instanceof ApiError ? error.message : 'Gagal mengunggah file.', 'error');
  } finally {
    uploadingBrand.value = null;
  }
}

function clearBrand(type: 'logo' | 'favicon'): void {
  if (type === 'logo') form.store_logo_url = '';
  else form.store_favicon_url = '';
}

/** File hasil upload hilang/404 (mis. dibersihkan) — reset field agar
 *  admin tahu harus mengunggah ulang, bukan melihat gambar rusak. */
function onBrandPreviewError(type: 'logo' | 'favicon'): void {
  clearBrand(type);
  toast.push(
    type === 'logo'
      ? 'File logo tidak ditemukan di server — silakan unggah ulang lalu Simpan.'
      : 'File favicon tidak ditemukan di server — silakan unggah ulang lalu Simpan.',
    'error',
  );
}

onMounted(() => {
  void load();
  void loadBiteship();
});
</script>

<template>
  <div>
    <PageHeader title="Pengaturan" subtitle="Profil toko, brand, alamat, dan pengiriman">
      <template #actions>
        <button
          type="button"
          class="btn btn-outline"
          :disabled="loading || saving"
          @click="reload"
        >
          <AppIcon name="refresh" :size="16" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
        <button type="button" class="btn btn-primary" :disabled="loading || saving" @click="save">
          Simpan
        </button>
      </template>
    </PageHeader>

    <div
      v-if="loadError && !loading"
      class="card flex flex-col items-center gap-3 p-8 text-center"
    >
      <AppIcon name="alert" :size="28" class="text-bad" />
      <p class="text-sm text-ink">{{ loadError }}</p>
      <button type="button" class="btn btn-primary" @click="load">Coba lagi</button>
    </div>

    <div v-else-if="loading" class="card p-5" aria-busy="true">
      <SkeletonRows :rows="8" :cols="3" />
    </div>

    <template v-else>
      <section class="card p-5">
        <h2 class="section-title">Profil Toko</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <FormField label="Nama Toko" required :error="errors.store_name">
            <input
              v-model="form.store_name"
              type="text"
              class="input"
              :class="{ 'input-err': errors.store_name }"
            />
          </FormField>
          <FormField label="Email Toko" required :error="errors.store_email">
            <input
              v-model="form.store_email"
              type="email"
              class="input"
              :class="{ 'input-err': errors.store_email }"
            />
          </FormField>
          <FormField label="Telepon Toko" hint="Dihubungi kurir saat penjemputan paket (kosong = nomor WhatsApp).">
            <input v-model="form.store_phone" type="tel" class="input" placeholder="08xxxxxxxxxx" />
          </FormField>
        </div>
      </section>

      <!-- Brand: logo & favicon -->
      <section class="card mt-5 p-5">
        <h2 class="section-title">Logo &amp; Favicon</h2>
        <p class="mt-1 text-xs text-muted">
          Logo tampil di header, footer, dan loader toko; favicon tampil di tab browser.
        </p>
        <div class="mt-4 grid gap-5 sm:grid-cols-2">
          <div>
            <p class="label">Logo toko</p>
            <div class="mt-2 flex items-center gap-3">
              <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-white p-1">
                <img
                  v-if="form.store_logo_url"
                  :src="form.store_logo_url"
                  alt="Logo toko"
                  class="max-h-full max-w-full object-contain"
                  @error="onBrandPreviewError('logo')"
                />
                <span v-else class="text-[10px] text-muted">Belum ada</span>
              </div>
              <div class="flex flex-col gap-2">
                <label class="btn btn-outline btn-sm cursor-pointer">
                  <input
                    type="file"
                    accept="image/*"
                    class="hidden"
                    :disabled="uploadingBrand === 'logo'"
                    @change="pickBrandFile('logo', $event)"
                  />
                  {{ uploadingBrand === 'logo' ? 'Mengunggah…' : form.store_logo_url ? 'Ganti logo' : 'Unggah logo' }}
                </label>
                <button
                  v-if="form.store_logo_url"
                  type="button"
                  class="btn btn-ghost btn-sm text-bad"
                  @click="clearBrand('logo')"
                >
                  Hapus
                </button>
              </div>
            </div>
          </div>
          <div>
            <p class="label">Favicon</p>
            <div class="mt-2 flex items-center gap-3">
              <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-white p-1">
                <img
                  v-if="form.store_favicon_url"
                  :src="form.store_favicon_url"
                  alt="Favicon"
                  class="max-h-full max-w-full object-contain"
                  @error="onBrandPreviewError('favicon')"
                />
                <span v-else class="text-[10px] text-muted">Belum ada</span>
              </div>
              <div class="flex flex-col gap-2">
                <label class="btn btn-outline btn-sm cursor-pointer">
                  <input
                    type="file"
                    accept="image/*"
                    class="hidden"
                    :disabled="uploadingBrand === 'favicon'"
                    @change="pickBrandFile('favicon', $event)"
                  />
                  {{ uploadingBrand === 'favicon' ? 'Mengunggah…' : form.store_favicon_url ? 'Ganti favicon' : 'Unggah favicon' }}
                </label>
                <button
                  v-if="form.store_favicon_url"
                  type="button"
                  class="btn btn-ghost btn-sm text-bad"
                  @click="clearBrand('favicon')"
                >
                  Hapus
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Alamat lengkap untuk asal pengiriman (kebutuhan ekspedisi) -->
      <section class="card mt-5 p-5">
        <h2 class="section-title">Alamat Toko (Asal Pengiriman)</h2>
        <p class="mt-1 text-xs text-muted">
          Satu-satunya sumber alamat gudang untuk ongkir checkout dan pemesanan kurir Biteship.
          Perubahan berlaku langsung setelah disimpan.
        </p>
        <div
          v-if="originStatus"
          class="mt-3 rounded-xl p-3 text-xs leading-relaxed"
          :class="originStatus.ready ? 'bg-ok/10 text-ink' : 'bg-warn/15 text-ink'"
          role="status"
        >
          <p v-if="originStatus.ready" class="font-semibold text-ok">
            ✓ Siap dipakai Biteship<span v-if="!originStatus.biteship_live" class="font-normal text-muted"> (ongkir checkout belum memakai Biteship production)</span>
          </p>
          <p v-else class="font-semibold text-warn">
            Belum siap — ongkir checkout memakai tarif tetap & tombol Proses (pesan kurir) ditolak.
          </p>
          <p v-if="!originStatus.ready" class="mt-1">Lengkapi: {{ originStatus.missing.join(', ') }}.</p>
          <p v-else class="mt-1 text-muted">Alamat jemput kurir: {{ originStatus.full_address }}</p>
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <FormField label="Alamat Jalan" class="sm:col-span-2" hint="Nama jalan, nomor, RT/RW, patokan.">
            <textarea v-model="form.store_address" class="textarea" placeholder="Jl. Melati No. 12, RT 03 RW 05"></textarea>
          </FormField>
          <FormField label="Kecamatan / Kelurahan">
            <input v-model="form.store_district" type="text" class="input" placeholder="Sawangan" />
          </FormField>
          <FormField label="Kota / Kabupaten">
            <input v-model="form.store_city" type="text" class="input" placeholder="Kota Depok" />
          </FormField>
          <FormField label="Provinsi">
            <input v-model="form.store_province" type="text" class="input" placeholder="Jawa Barat" />
          </FormField>
          <FormField label="Kode Pos" :error="errors.store_postal_code" hint="5 digit, pisahkan dari kota.">
            <input
              v-model="form.store_postal_code"
              type="text"
              inputmode="numeric"
              maxlength="5"
              class="input"
              :class="{ 'input-err': errors.store_postal_code }"
              placeholder="16511"
            />
          </FormField>
          <FormField label="Latitude" :error="errors.store_latitude" hint="Koordinat asal (opsional, untuk kurir instan).">
            <input
              v-model="form.store_latitude"
              type="text"
              inputmode="decimal"
              class="input"
              :class="{ 'input-err': errors.store_latitude }"
              placeholder="-6.4021"
            />
          </FormField>
          <FormField label="Longitude" :error="errors.store_longitude">
            <input
              v-model="form.store_longitude"
              type="text"
              inputmode="decimal"
              class="input"
              :class="{ 'input-err': errors.store_longitude }"
              placeholder="106.7942"
            />
          </FormField>
        </div>
      </section>

      <section class="card mt-5 p-5">
        <h2 class="section-title">Pembayaran (Transfer BCA &amp; QRIS)</h2>
        <p class="mt-1 text-sm text-muted">
          Pelanggan membayar manual lalu mengunggah bukti; verifikasi di menu Pesanan → tab <b>Perlu Verifikasi</b>.
        </p>
        <div class="mt-4 grid gap-6 lg:grid-cols-2">
          <div class="space-y-4">
            <FormField label="Bank">
              <input v-model="form.bank_name" class="input" placeholder="BCA" />
            </FormField>
            <FormField label="Nomor rekening" :error="errors.bank_account_number">
              <input
                v-model="form.bank_account_number"
                inputmode="numeric"
                class="input font-mono tracking-wide"
                :class="{ 'input-err': errors.bank_account_number }"
                placeholder="5485229598"
              />
            </FormField>
            <FormField label="Atas nama" :error="errors.bank_account_name">
              <input
                v-model="form.bank_account_name"
                class="input"
                :class="{ 'input-err': errors.bank_account_name }"
                placeholder="Nama pemilik rekening"
              />
            </FormField>
          </div>
          <div class="space-y-4">
            <FormField label="Nama merchant QRIS" hint="Tertulis di gambar QRIS — membantu pelanggan memastikan tujuan benar.">
              <input v-model="form.qris_merchant_name" class="input" placeholder="CANDRA FOOD STORE - GROCERY" />
            </FormField>
            <FormField label="Gambar QRIS" hint="JPG/PNG/WEBP maks. 5 MB — langsung tersimpan saat diunggah.">
              <div class="flex items-start gap-3">
                <div class="flex h-36 w-28 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-white">
                  <img v-if="form.qris_image" :src="assetUrl(form.qris_image)" alt="QRIS toko" class="h-full w-full object-contain" />
                  <span v-else class="text-xs text-muted">Belum ada</span>
                </div>
                <label class="btn btn-outline btn-sm cursor-pointer">
                  <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" :disabled="uploadingQris" @change="pickQrisFile" />
                  <AppIcon name="upload" :size="14" />
                  {{ uploadingQris ? 'Mengunggah…' : form.qris_image ? 'Ganti QRIS' : 'Unggah QRIS' }}
                </label>
              </div>
            </FormField>
          </div>
        </div>
      </section>

      <section class="card mt-5 p-5">
        <h2 class="section-title">Nomor WhatsApp</h2>
        <div class="mt-4 max-w-sm">
          <FormField
            label="Nomor WhatsApp"
            :error="errors.whatsapp_number"
            hint="Dipakai untuk notifikasi dan OTP pelanggan."
          >
            <input
              v-model="form.whatsapp_number"
              type="tel"
              class="input"
              :class="{ 'input-err': errors.whatsapp_number }"
              placeholder="081234567890"
            />
          </FormField>
        </div>
      </section>

      <section class="card mt-5 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="section-title">Ekspedisi</h2>
            <p class="mt-1 text-xs text-muted">Pilihan kurir &amp; layanan diambil dari Biteship — harga &amp; estimasi ongkir ikut otomatis dari Biteship.</p>
          </div>
          <button type="button" class="btn btn-outline btn-sm" @click="togglePicker">
            <AppIcon name="plus" :size="14" />
            Tambah dari Biteship
          </button>
        </div>

        <!-- Panel pemilihan layanan Biteship -->
        <div v-if="pickerOpen" class="mt-3 rounded-lg border border-line bg-bg p-3">
          <div class="flex items-center justify-between">
            <p class="label">Daftar layanan Biteship</p>
            <button type="button" class="btn btn-ghost btn-sm" @click="pickerOpen = false">Tutup</button>
          </div>

          <p v-if="biteshipLoading" class="mt-2 text-sm text-muted">Memuat daftar ekspedisi dari Biteship…</p>
          <div v-else-if="biteshipError" class="mt-2 flex items-center gap-2 text-sm text-bad">
            <span>{{ biteshipError }}</span>
            <button type="button" class="btn btn-ghost btn-sm" @click="loadBiteship">Coba lagi</button>
          </div>

          <div v-else class="mt-3 max-h-80 space-y-3 overflow-y-auto">
            <div v-for="c in biteshipList" :key="c.code">
              <p class="text-sm font-semibold text-ink">{{ c.name }}</p>
              <div class="mt-1.5 flex flex-wrap gap-1.5">
                <button
                  v-for="service in c.services"
                  :key="`${c.code}-${service}`"
                  type="button"
                  class="rounded-full border px-2.5 py-1 text-xs"
                  :class="
                    form.couriers.some((r) => r.courier === c.code && r.service === service)
                      ? 'border-brand-teal bg-brand-teal/10 text-brand-teal'
                      : 'border-line text-ink hover:border-brand-teal'
                  "
                  @click="addFromBiteship(c.code, service)"
                >
                  {{ service }}
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="table-wrap mt-3">
          <table class="table">
            <thead>
              <tr>
                <th class="th">Kurir</th>
                <th class="th">Layanan</th>
                <th class="th">Aktif</th>
                <th class="th w-16"><span class="sr-only">Aksi</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, index) in form.couriers" :key="index">
                <td class="td">
                  <input
                    :value="row.courier"
                    type="text"
                    class="input bg-bg text-muted"
                    :class="{ 'input-err': courierErrors[index]?.courier }"
                    readonly
                    tabindex="-1"
                    aria-label="Kurir (dipilih dari Biteship)"
                  />
                  <span v-if="courierErrors[index]?.courier" class="field-err">
                    {{ courierErrors[index]?.courier }}
                  </span>
                </td>
                <td class="td">
                  <input
                    :value="row.service"
                    type="text"
                    class="input bg-bg text-muted"
                    :class="{ 'input-err': courierErrors[index]?.service }"
                    readonly
                    tabindex="-1"
                    aria-label="Layanan (dipilih dari Biteship)"
                  />
                  <span v-if="courierErrors[index]?.service" class="field-err">
                    {{ courierErrors[index]?.service }}
                  </span>
                </td>
                <td class="td">
                  <input
                    v-model="row.is_active"
                    type="checkbox"
                    class="h-4 w-4 accent-teal"
                    :aria-label="`Aktifkan ${row.courier || 'kurir'} ${row.service}`"
                  />
                </td>
                <td class="td">
                  <button
                    type="button"
                    class="btn btn-ghost btn-sm text-bad"
                    aria-label="Hapus ekspedisi"
                    @click="removeCourierRow(index)"
                  >
                    <AppIcon name="trash" :size="16" />
                  </button>
                </td>
              </tr>
              <tr v-if="form.couriers.length === 0">
                <td class="td text-sm text-muted" colspan="4">
                  Belum ada ekspedisi aktif. Klik “Tambah dari Biteship”. Harga &amp; estimasi otomatis dari Biteship — tidak diatur manual.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
