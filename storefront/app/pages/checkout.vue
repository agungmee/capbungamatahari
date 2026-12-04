<script setup lang="ts">
import type { Address, ShippingRate, PaymentMethod } from '@cbm/shared';
import { formatRupiah, PAYMENT_LABELS, isValidPhone } from '@cbm/shared';
import { useCartStore } from '~/stores/cart';
import { useAuthStore } from '~/stores/auth';

useHead({ title: 'Checkout — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const cart = useCartStore();
const auth = useAuthStore();

const step = ref(1);
const addresses = ref<Address[]>([]);
const selectedAddress = ref<Address | null>(null);
const showAddressForm = ref(false);
const rates = ref<ShippingRate[]>([]);
const selectedRate = ref<ShippingRate | null>(null);
const voucherCode = ref('');
const voucherApplied = ref<{ code: string; type: string; discount: number } | null>(null);
const voucherError = ref('');
// Pembayaran manual: transfer BCA atau QRIS toko — bukti diunggah setelah
// checkout lalu diverifikasi admin.
const paymentMethod = ref<PaymentMethod | ''>('transfer_bca');
const PAYMENT_OPTIONS: { method: PaymentMethod; title: string; desc: string; logo: string; logoClass: string }[] = [
  { method: 'transfer_bca', title: 'Transfer Bank BCA', desc: 'Transfer ke rekening BCA toko, lalu unggah bukti.', logo: '/payment/bca.png', logoClass: 'h-5' },
  { method: 'qris', title: 'QRIS', desc: 'Scan pakai m-banking atau e-wallet apa pun (GoPay, OVO, DANA, ShopeePay…).', logo: '/payment/qris.png', logoClass: 'h-6' },
];
const notes = ref('');
const placing = ref(false);
const placeError = ref('');

// Address form
const form = reactive({ label: '', recipient: '', phone: '', province: '', city: '', district: '', postal_code: '', detail: '' });
const formErrors = reactive<Record<string, string>>({});

/** Mode edit alamat: id (akun terlogin) atau indeks daftar (tamu). */
const editingId = ref<number | null>(null);
const editingLocalIdx = ref<number | null>(null);

const GUEST_ADDRESSES_KEY = 'cbm_guest_addresses';

function loadGuestAddresses(): void {
  try {
    const raw = localStorage.getItem(GUEST_ADDRESSES_KEY);
    const list = raw ? (JSON.parse(raw) as Address[]) : [];
    if (Array.isArray(list) && list.length) {
      addresses.value = list;
      selectedAddress.value = list[0];
      loadRates();
    }
  } catch { /* data lokal rusak → abaikan */ }
}

function persistGuestAddresses(): void {
  try {
    localStorage.setItem(GUEST_ADDRESSES_KEY, JSON.stringify(addresses.value));
  } catch { /* kuota penuh → abaikan */ }
}

function fillAddressForm(a: Address): void {
  form.label = a.label ?? '';
  form.recipient = a.recipient;
  form.phone = a.phone;
  form.province = a.province;
  form.city = a.city;
  form.district = a.district;
  form.postal_code = a.postal_code;
  form.detail = a.detail;
}

function startEdit(a: Address, idx: number): void {
  fillAddressForm(a);
  editingId.value = a.id ?? null;
  editingLocalIdx.value = a.id == null ? idx : null;
  showAddressForm.value = true;
}

function resetEditing(): void {
  editingId.value = null;
  editingLocalIdx.value = null;
}

const isEditing = computed(() => editingId.value != null || editingLocalIdx.value != null);

onMounted(async () => {
  await cart.fetch();
  if (!cart.cart?.items.length) navigateTo('/keranjang');
  // Belum ada pilihan (langsung ke /checkout) → semua item dianggap terpilih.
  if (cart.selectedIds !== null && cart.selectedCount === 0) cart.setAllSelected(true);
  // Voucher diterapkan di keranjang ikut terbawa.
  if (cart.voucher) voucherApplied.value = cart.voucher;
  track('begin_checkout', { value: cart.selectedSubtotal, items: cart.selectedCount });
  if (auth.isAuthenticated) await loadAddresses();
  else loadGuestAddresses(); // tamu: alamat tersimpan lokal supaya tak perlu isi ulang
});

async function loadAddresses() {
  try {
    const { data } = await apiFetch<Address[]>('/me/addresses');
    addresses.value = data;
    if (data.length && !selectedAddress.value) {
      selectedAddress.value = data.find((a) => a.is_default) ?? data[0];
      loadRates();
    }
  } catch { addresses.value = []; }
}

// Berat nyata Σ(variant × qty) — identik dgn hitungan backend, jadi tarif
// yang dipilih dan divalidasi saat checkout selalu cocok (sebelumnya pakai
// perkiraan 500 g/item dan menolak pesanan berisi banyak barang).
const totalWeight = computed(() =>
  cart.selectedItems.reduce(
    (sum, item) => sum + (item.variant?.weight_gram ?? 500) * item.quantity,
    0,
  ),
);

async function loadRates() {
  if (!selectedAddress.value) return;
  try {
    const { data } = await apiFetch<ShippingRate[]>('/shipping/rates', {
      method: 'POST',
      body: {
        address: {
          province: selectedAddress.value.province,
          city: selectedAddress.value.city,
          district: selectedAddress.value.district,
          postal_code: selectedAddress.value.postal_code,
        },
        total_weight_gram: totalWeight.value,
      },
    });
    rates.value = data; // sudah urut termurah
    selectedRate.value = data[0] ?? null;
    if (selectedRate.value) track('add_shipping_info', { shipping_tier: `${selectedRate.value.courier} ${selectedRate.value.service}` });
  } catch { rates.value = []; }
}

/* ---------- Pilih wilayah manual berjenjang (Provinsi -> Kelurahan) ----------
 * Dataset wilayah (prov/kab/kec/kel) via proxy /shipping/wilayah; kode pos
 * diambil dari Maps API Biteship setelah kecamatan dipilih. */
interface Wilayah {
  id: string;
  name: string;
}

const provinces = ref<Wilayah[]>([]);
const regencies = ref<Wilayah[]>([]);
const districts = ref<Wilayah[]>([]);
const villages = ref<Wilayah[]>([]);
const provincePick = ref('');
const regencyPick = ref('');
const districtPick = ref('');
const villagePick = ref('');
const wilayahLoading = ref(false);
const wilayahError = ref('');
const villageName = ref('');

function wilayahName(list: Wilayah[], id: string): string {
  return list.find((w) => w.id === id)?.name ?? '';
}

async function loadWilayah(level: 'provinces' | 'regencies' | 'districts' | 'villages', id?: string): Promise<Wilayah[]> {
  wilayahLoading.value = true;
  wilayahError.value = '';
  try {
    const { data } = await apiFetch<{ items: Wilayah[] }>('/shipping/wilayah', { method: 'POST', body: { level, id } });
    return (data?.items ?? []).map((w) => ({ id: String(w.id), name: w.name }));
  } catch {
    wilayahError.value = 'Gagal memuat data wilayah — coba lagi.';
    return [];
  } finally {
    wilayahLoading.value = false;
  }
}

/** Kode pos dari pencarian area Biteship utk kecamatan terpilih. */
async function fetchKodePos(): Promise<void> {
  const district = wilayahName(districts.value, districtPick.value);
  const regency = wilayahName(regencies.value, regencyPick.value);
  if (!district) return;
  try {
    const keyword = [district, regency.replace(/^(KABUPATEN|KOTA)\s+/i, '')].filter(Boolean).join(' ');
    const { data } = await apiFetch<{ areas: { postal_code: string | null }[] }>('/shipping/areas', { method: 'POST', body: { keyword } });
    const postal = data?.areas?.[0]?.postal_code;
    if (postal) form.postal_code = postal;
    delete formErrors.postal_code;
  } catch { /* biarkan kolom kode pos manual */ }
}

async function onProvinceChange(): Promise<void> {
  regencies.value = []; districts.value = []; villages.value = [];
  regencyPick.value = ''; districtPick.value = ''; villagePick.value = ''; villageName.value = '';
  form.city = ''; form.district = '';
  form.province = wilayahName(provinces.value, provincePick.value);
  if (!provincePick.value) return;
  regencies.value = await loadWilayah('regencies', provincePick.value);
}

async function onRegencyChange(): Promise<void> {
  districts.value = []; villages.value = [];
  districtPick.value = ''; villagePick.value = ''; villageName.value = '';
  form.district = '';
  form.city = wilayahName(regencies.value, regencyPick.value);
  if (!regencyPick.value) return;
  districts.value = await loadWilayah('districts', regencyPick.value);
}

async function onDistrictChange(): Promise<void> {
  villages.value = []; villagePick.value = ''; villageName.value = '';
  if (!districtPick.value) return;
  form.district = wilayahName(districts.value, districtPick.value);
  villages.value = await loadWilayah('villages', districtPick.value);
  await fetchKodePos();
}

/** Kode pos spesifik kelurahan — satu kecamatan bisa punya beberapa
 *  kode pos, jadi kodepos di-refresh setiap kelurahan berganti. */
async function fetchKodePosVillage(): Promise<void> {
  const village = villageName.value;
  const district = wilayahName(districts.value, districtPick.value);
  const city = wilayahName(regencies.value, regencyPick.value);
  if (!village || !district || !city) return;
  try {
    const { data } = await apiFetch<{ postal_code: string | null }>('/shipping/kodepos', {
      method: 'POST',
      body: { village, district, city },
    });
    if (data?.postal_code) {
      form.postal_code = data.postal_code;
      delete formErrors.postal_code;
    }
  } catch { /* biarkan kodepos sebelumnya / kolom manual */ }
}

function onVillageChange(): void {
  villageName.value = wilayahName(villages.value, villagePick.value);
  void fetchKodePosVillage();
}

/** Alamat lengkap + kelurahan terpilih (kelurahan tak punya kolom kontrak
 *  terpisah — disisipkan ke 'detail' agar terbawa ke ekspedisi). */
function addressPayload(): { detail: string } {
  const detail = form.detail.trim();
  if (villageName.value && !detail.toLowerCase().includes(villageName.value.toLowerCase())) {
    return { detail: detail ? `${detail}, Kel. ${villageName.value}` : `Kel. ${villageName.value}` };
  }
  return { detail };
}

/** Muat daftar provinsi sekali saat form alamat dibuka. */
watch(showAddressForm, async (open) => {
  if (open && provinces.value.length === 0) {
    provinces.value = await loadWilayah('provinces');
  }
});

/** Pilih kurir dari dropdown (step Pengiriman). */
function onRateChange(event: Event): void {
  const idx = Number((event.target as HTMLSelectElement).value);
  const picked = rates.value[idx];
  if (!picked) return;
  selectedRate.value = picked;
  track('add_shipping_info', { shipping_tier: `${picked.courier} ${picked.service}` });
}

function validateAddress(): boolean {
  Object.keys(formErrors).forEach((k) => delete formErrors[k]);
  if (!form.recipient.trim()) formErrors.recipient = 'Nama penerima wajib diisi';
  if (!isValidPhone(form.phone)) formErrors.phone = 'Nomor WhatsApp tidak valid (08… atau +62…)';
  if (!form.province.trim()) formErrors.province = 'Provinsi wajib diisi';
  if (!form.city.trim()) formErrors.city = 'Kota wajib diisi';
  if (!/^\d{5}$/.test(form.postal_code)) formErrors.postal_code = 'Kode pos 5 digit';
  if (form.detail.trim().length < 10) formErrors.detail = 'Alamat minimal 10 karakter';
  return Object.keys(formErrors).length === 0;
}

const addressError = ref('');

async function saveAddress() {
  addressError.value = '';
  if (!validateAddress()) {
    return false;
  }

  // Mode edit — perbaiki alamat terpilih langsung dari halaman checkout.
  if (editingId.value != null) {
    try {
      const { data } = await apiFetch<Address>(`/me/addresses/${editingId.value}`, {
        method: 'PATCH',
        body: { ...form, ...addressPayload() },
      });
      const idx = addresses.value.findIndex((x) => x.id === editingId.value);
      if (idx >= 0) addresses.value[idx] = data;
      if (selectedAddress.value?.id === editingId.value) selectedAddress.value = data;
      resetEditing();
      showAddressForm.value = false;
      loadRates();
      return true;
    } catch (err) {
      addressError.value = err instanceof Error ? err.message : 'Gagal menyimpan alamat';
      return false;
    }
  }
  if (editingLocalIdx.value != null) {
    const merged: Address = { ...form, ...addressPayload(), id: undefined };
    addresses.value[editingLocalIdx.value] = merged;
    selectedAddress.value = merged;
    persistGuestAddresses();
    resetEditing();
    showAddressForm.value = false;
    loadRates();
    return true;
  }

  // Tamu: simpan ke server tidak mungkin (butuh login) — simpan ke
  // penyimpanan lokal perangkat supaya refresh / order berikutnya tak
  // perlu isi ulang.
  if (!auth.isAuthenticated) {
    const local: Address = { ...form, ...addressPayload(), id: undefined };
    addresses.value.push(local);
    selectedAddress.value = local;
    persistGuestAddresses();
    showAddressForm.value = false;
    loadRates();
    return true;
  }
  try {
    const { data } = await apiFetch<Address>('/me/addresses', { method: 'POST', body: { ...form, ...addressPayload() } });
    addresses.value.push(data);
    selectedAddress.value = data;
    showAddressForm.value = false;
    loadRates();
    return true;
  } catch (err) {
    if (err instanceof ApiError && err.errors) {
      if (err.errors.message && !Object.keys(err.errors).some((k) => k !== 'message')) {
        addressError.value = err.errors.message[0] ?? 'Gagal menyimpan alamat';
      }
      for (const [k, v] of Object.entries(err.errors)) {
        if (k !== 'message') formErrors[k] = v[0] ?? 'Tidak valid';
      }
    } else {
      addressError.value = err instanceof Error ? err.message : 'Gagal menyimpan alamat';
    }
    return false;
  }
}

async function chooseAddress(a: Address) {
  selectedAddress.value = a;
  await loadRates();
}

async function applyVoucher() {
  voucherError.value = '';
  if (!voucherCode.value.trim()) return;
  try {
    const { data } = await cart.validateVoucher(voucherCode.value.trim(), cart.selectedSubtotal);
    voucherApplied.value = data;
  } catch (err) {
    voucherError.value = err instanceof Error ? err.message : 'Voucher tidak valid';
    voucherApplied.value = null;
  }
}

const discount = computed(() => voucherApplied.value?.discount ?? 0);
const shippingCost = computed(() => selectedRate.value?.cost ?? 0);
const grandTotal = computed(() => Math.max(0, cart.selectedSubtotal - discount.value + shippingCost.value));

async function placeOrder() {
  placeError.value = '';
  if (!selectedAddress.value || !selectedRate.value || !paymentMethod.value) {
    placeError.value = 'Lengkapi alamat, pengiriman, dan metode pembayaran.';
    return;
  }
  placing.value = true;
  try {
    const body: Record<string, unknown> = {
      courier: selectedRate.value.courier,
      service: selectedRate.value.service,
      shipping_cost: selectedRate.value.cost,
      payment_method: paymentMethod.value,
    };
    if (selectedAddress.value.id) {
      body.address_id = selectedAddress.value.id;
    } else {
      // Tamu: kirim snapshot alamat langsung (kontrak POST /checkout)
      const { id: _id, is_default: _d, ...snapshot } = selectedAddress.value;
      body.address = snapshot;
    }
    if (voucherApplied.value) body.voucher_code = voucherApplied.value.code;
    if (notes.value.trim()) body.notes = notes.value.trim();
    // Hanya item terpilih yang dibayar — sisanya tetap di keranjang.
    body.item_ids = cart.selectedItems.map((i) => i.id);

    const { data } = await apiFetch<{ order: { order_number: string } }>('/checkout', { method: 'POST', body });
    track('purchase', { transaction_id: data.order.order_number, value: grandTotal.value, shipping: shippingCost.value });
    navigateTo(`/pembayaran/${data.order.order_number}`);
  } catch (err) {
    placeError.value = err instanceof Error ? err.message : 'Gagal membuat pesanan';
  } finally {
    placing.value = false;
  }
}

const steps = [
  { n: 1, label: 'Alamat pengiriman' },
  { n: 2, label: 'Pengiriman' },
  { n: 3, label: 'Voucher' },
  { n: 4, label: 'Metode pembayaran' },
  { n: 5, label: 'Ringkasan & bayar' },
];
</script>

<template>
  <div class="pb-40">
    <AppHeader back title="Checkout" />

    <div v-if="!cart.cart?.items.length" class="p-6 text-center text-[14px] text-muted">Memuat keranjang…</div>

    <div v-else class="space-y-3 p-3">
      <div v-for="s in steps" :key="s.n" class="overflow-hidden rounded-md bg-surface shadow-card">
        <button class="flex w-full items-center gap-3 p-3 text-left" @click="step = s.n">
          <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[13px] font-700" :class="step === s.n ? 'bg-brand-teal text-white' : 'bg-line text-muted'">{{ s.n }}</span>
          <span class="flex-1 text-[14px] font-600 text-ink">{{ s.label }}</span>
          <span class="text-[12px] text-muted">
            {{ s.n === 1 ? (selectedAddress?.recipient ?? 'Pilih') : s.n === 2 ? (selectedRate ? `${selectedRate.courier} ${selectedRate.service}` : 'Pilih') : s.n === 4 ? (paymentMethod ? PAYMENT_LABELS[paymentMethod] : 'Pilih') : s.n === 5 ? formatRupiah(grandTotal) : voucherApplied ? voucherApplied.code : 'Tambah' }}
          </span>
        </button>

        <!-- 1 Alamat -->
        <div v-if="step === 1 && s.n === 1" class="border-t border-line p-3">
          <div v-if="addresses.length" class="space-y-2">
            <div
              v-for="(a, idx) in addresses"
              :key="a.id ?? `lokal-${idx}`"
              class="rounded-md border"
              :class="selectedAddress?.id === a.id || (a.id == null && selectedAddress === a) ? 'border-brand-teal bg-brand-teal/5' : 'border-line'"
            >
              <label class="flex items-start gap-2 p-2.5">
                <input type="radio" :checked="selectedAddress?.id === a.id || (a.id == null && selectedAddress === a)" class="mt-0.5 accent-[#3F6B4E]" @change="chooseAddress(a)" />
                <span class="text-[13px]">
                  <span class="font-600 text-ink">{{ a.recipient }}</span> · {{ a.phone }}<br />
                  <span class="text-muted">{{ a.detail }}, {{ a.district }}, {{ a.city }}, {{ a.province }} {{ a.postal_code }}</span>
                </span>
              </label>
              <div class="flex justify-end border-t border-line px-2.5 py-1.5">
                <button
                  type="button"
                  class="text-[12px] font-600 text-brand-teal"
                  @click="startEdit(a, idx)"
                >
                  Edit alamat
                </button>
              </div>
            </div>
          </div>
          <p v-else class="mb-2 text-[13px] text-muted">Belum ada alamat tersimpan.</p>

          <button
            class="tap mt-2 text-[13px] font-600 text-brand-teal"
            @click="showAddressForm ? (showAddressForm = false, resetEditing()) : showAddressForm = true"
          >
            {{ showAddressForm ? (isEditing ? 'Batal edit' : 'Batal tambah') : '+ Tambah alamat baru' }}
          </button>

          <form v-if="showAddressForm" class="mt-3 space-y-2" @submit.prevent="saveAddress">
            <p v-if="isEditing" class="text-[12px] font-600 text-brand-teal">Ubah alamat terpilih</p>
            <div><input v-model="form.label" placeholder="Label (rumah/kantor)" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="formErrors.label ? 'border-danger' : 'border-line'" /></div>
            <div><input v-model="form.recipient" placeholder="Nama penerima" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="formErrors.recipient ? 'border-danger shake' : 'border-line'" /><p v-if="formErrors.recipient" class="mt-1 text-[11px] text-danger">{{ formErrors.recipient }}</p></div>
            <div><input v-model="form.phone" type="tel" placeholder="Nomor WhatsApp (08…)" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="formErrors.phone ? 'border-danger shake' : 'border-line'" /><p v-if="formErrors.phone" class="mt-1 text-[11px] text-danger">{{ formErrors.phone }}</p></div>
            <!-- Pilih wilayah manual berjenjang: Provinsi -> Kabupaten ->
                 Kecamatan -> Kelurahan; kode pos terisi otomatis dari
                 Maps API Biteship setelah kecamatan dipilih. -->
            <div class="grid grid-cols-2 gap-2">
              <div>
                <select v-model="provincePick" class="w-full rounded-md border border-line px-3 py-2 text-[16px]" :disabled="wilayahLoading" @change="onProvinceChange">
                  <option value="" disabled>Provinsi</option>
                  <option v-for="w in provinces" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
                <p v-if="!provinces.length" class="mt-1 text-[11px] text-muted">Memuat provinsi…</p>
              </div>
              <div>
                <select v-model="regencyPick" class="w-full rounded-md border border-line px-3 py-2 text-[16px]" :disabled="!provincePick || wilayahLoading" @change="onRegencyChange">
                  <option value="" disabled>Kabupaten / Kota</option>
                  <option v-for="w in regencies" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
              </div>
              <div>
                <select v-model="districtPick" class="w-full rounded-md border border-line px-3 py-2 text-[16px]" :disabled="!regencyPick || wilayahLoading" @change="onDistrictChange">
                  <option value="" disabled>Kecamatan</option>
                  <option v-for="w in districts" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
              </div>
              <div>
                <select v-model="villagePick" class="w-full rounded-md border border-line px-2 py-2 text-[16px]" :disabled="!districtPick || wilayahLoading" @change="onVillageChange">
                  <option value="" disabled>Kelurahan</option>
                  <option v-for="w in villages" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
              </div>
            </div>
            <p v-if="wilayahError" class="mt-1 text-[11px] text-danger">{{ wilayahError }}</p>
            <div>
              <input
                v-model="form.postal_code"
                inputmode="numeric"
                maxlength="5"
                placeholder="Kode pos (terisi otomatis, boleh dikoreksi)"
                class="w-full rounded-md border px-3 py-2 text-[16px]"
                :class="formErrors.postal_code ? 'border-danger shake' : 'border-line'"
              />
            </div>
            <p v-if="formErrors.postal_code" class="text-[11px] text-danger">{{ formErrors.postal_code }}</p>
            <div><textarea v-model="form.detail" rows="2" placeholder="Alamat lengkap (min. 10 karakter)" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="formErrors.detail ? 'border-danger shake' : 'border-line'" /><p v-if="formErrors.detail" class="mt-1 text-[11px] text-danger">{{ formErrors.detail }}</p></div>
            <p v-if="addressError" class="text-[12px] text-danger">{{ addressError }}</p>
            <button type="submit" class="tap w-full rounded-full bg-brand-teal py-2.5 text-[14px] font-700 text-white">{{ isEditing ? 'Simpan perubahan' : 'Simpan alamat' }}</button>
          </form>
        </div>

        <!-- 2 Pengiriman -->
        <div v-if="step === 2 && s.n === 2" class="border-t border-line p-3">
          <p v-if="!selectedAddress" class="text-[13px] text-muted">Pilih alamat dulu di langkah 1.</p>
          <div v-else-if="!rates.length" class="text-[13px] text-muted">Memuat ongkir…</div>
          <div v-else>
            <label class="mb-1.5 block text-[12px] font-600 text-muted">Pilih kurir &amp; layanan (harga otomatis dari Biteship)</label>
            <select
              class="w-full rounded-md border border-line bg-white px-3 py-3 text-[15px] text-ink"
              :value="rates.indexOf(selectedRate)"
              @change="onRateChange"
            >
              <option v-for="(r, i) in rates" :key="`${r.courier}-${r.service}`" :value="i">
                {{ r.courier.toUpperCase() }} {{ r.service }} — {{ formatRupiah(r.cost) }} · {{ r.etd_days }} hari
              </option>
            </select>
            <p v-if="selectedRate" class="mt-2 text-[12px] text-muted">
              Estimasi tiba <span class="font-600 text-ink">{{ selectedRate.etd_days }} hari</span> · ongkir
              <span class="font-600 text-ink">{{ formatRupiah(selectedRate.cost) }}</span> — dihitung langsung dari Biteship.
            </p>
          </div>
        </div>

        <!-- 3 Voucher -->
        <div v-if="step === 3 && s.n === 3" class="border-t border-line p-3">
          <div class="flex gap-2">
            <input v-model="voucherCode" placeholder="Kode voucher" class="w-full rounded-md border border-line px-3 py-2 text-[16px] uppercase" />
            <button class="tap shrink-0 rounded-full bg-brand-teal px-4 text-[13px] font-700 text-white" @click="applyVoucher">Terapkan</button>
          </div>
          <p v-if="voucherError" class="mt-1 text-[11px] text-danger">{{ voucherError }}</p>
          <p v-if="voucherApplied" class="mt-2 flex items-center justify-between rounded-md bg-pastel-mint/40 p-2 text-[13px] text-success">
            <span>Voucher {{ voucherApplied.code }} diterapkan (−{{ formatRupiah(voucherApplied.discount) }})</span>
            <button class="ml-2 shrink-0 text-[12px] font-600 text-danger" @click="voucherApplied = null; cart.clearVoucher(); voucherCode = ''">Hapus</button>
          </p>
        </div>

        <!-- 4 Pembayaran: transfer BCA atau QRIS (manual, diverifikasi admin) -->
        <div v-if="step === 4 && s.n === 4" class="border-t border-line p-3">
          <div role="radiogroup" aria-label="Metode pembayaran" class="space-y-2.5">
            <button
              v-for="opt in PAYMENT_OPTIONS"
              :key="opt.method"
              type="button"
              role="radio"
              :aria-checked="paymentMethod === opt.method"
              class="tap flex w-full items-center gap-3 rounded-2xl border bg-surface p-3.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
              :class="paymentMethod === opt.method ? 'border-brand-teal bg-pastel-mint/40 ring-1 ring-brand-teal' : 'border-line hover:border-brand-teal/50'"
              @click="paymentMethod = opt.method"
            >
              <span class="flex h-11 w-16 shrink-0 items-center justify-center rounded-xl border border-line bg-white px-2">
                <img :src="opt.logo" :alt="opt.title" :class="opt.logoClass" class="w-auto object-contain" />
              </span>
              <span class="min-w-0 flex-1">
                <span class="block text-[14px] font-700 text-ink">{{ opt.title }}</span>
                <span class="mt-0.5 block text-[12px] leading-snug text-muted">{{ opt.desc }}</span>
              </span>
              <span
                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2"
                :class="paymentMethod === opt.method ? 'border-brand-teal' : 'border-line'"
                aria-hidden="true"
              >
                <span v-if="paymentMethod === opt.method" class="h-2.5 w-2.5 rounded-full bg-brand-teal" />
              </span>
            </button>
          </div>
          <p class="mt-3 flex gap-2 rounded-xl bg-brand-yellow/50 p-3 text-[12px] leading-relaxed text-ink/80">
            <svg class="mt-0.5 shrink-0" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10" /><path d="M12 16v-4M12 8h.01" /></svg>
            <span>Setelah pesanan dibuat, kamu mendapat <b>kode pembayaran</b> dan <b>nominal unik</b>. Bayar dalam 24 jam lalu unggah bukti — admin memverifikasi dan pesanan langsung diproses.</span>
          </p>
        </div>

        <!-- 5 Ringkasan -->
        <div v-if="step === 5 && s.n === 5" class="border-t border-line p-3">
          <dl class="space-y-1.5 text-[13px]">
            <div class="flex justify-between"><dt class="text-muted">Subtotal ({{ cart.selectedCount }} item)</dt><dd>{{ formatRupiah(cart.selectedSubtotal) }}</dd></div>
            <div v-if="discount > 0" class="flex justify-between"><dt class="text-muted">Diskon voucher</dt><dd class="text-success">−{{ formatRupiah(discount) }}</dd></div>
            <div class="flex justify-between"><dt class="text-muted">Ongkir</dt><dd>{{ selectedRate ? formatRupiah(shippingCost) : '—' }}</dd></div>
            <div class="flex justify-between border-t border-line pt-1.5"><dt class="font-700 text-ink">Total</dt><dd class="heading-font text-[16px] font-700 text-brand-teal">{{ formatRupiah(grandTotal) }}</dd></div>
          </dl>
          <input v-model="notes" placeholder="Catatan (opsional)" class="mt-3 w-full rounded-md border border-line px-3 py-2 text-[16px]" />
        </div>
      </div>

      <p v-if="placeError" class="px-1 text-[12px] text-danger">{{ placeError }}</p>
      <button
        class="tap sticky bottom-[var(--bottom-bar-h)] mt-2 w-full rounded-full bg-brand-teal py-3.5 text-[15px] font-700 text-white active:bg-brand-teal-dark lg:bottom-0"
        :disabled="placing"
        @click="placeOrder"
      >{{ placing ? 'Memproses…' : 'Buat Pesanan' }}</button>
    </div>
  </div>
</template>
