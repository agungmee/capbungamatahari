<script setup lang="ts">
import type { Address } from '@cbm/shared';
import { isValidPhone } from '@cbm/shared';
import { useAuthStore } from '~/stores/auth';

useHead({ title: 'Alamat — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const auth = useAuthStore();
const addresses = ref<Address[]>([]);
const loading = ref(true);
const editing = ref<Address | null>(null);
const formOpen = ref(false);
const form = reactive({ label: '', recipient: '', phone: '', province: '', city: '', district: '', postal_code: '', detail: '' });
const errors = reactive<Record<string, string>>({});

onMounted(async () => {
  auth.init();
  if (!auth.isAuthenticated) { navigateTo('/masuk'); return; }
  await load();
});

async function load() {
  try { const { data } = await apiFetch<Address[]>('/me/addresses'); addresses.value = data; } catch { addresses.value = []; } finally { loading.value = false; }
}

function openForm(a?: Address) {
  editing.value = a ?? null;
  Object.assign(form, a ? { label: a.label, recipient: a.recipient, phone: a.phone, province: a.province, city: a.city, district: a.district, postal_code: a.postal_code, detail: a.detail } : { label: '', recipient: '', phone: '', province: '', city: '', district: '', postal_code: '', detail: '' });
  Object.keys(errors).forEach((k) => delete errors[k]);
  formOpen.value = true;
}

function validate(): boolean {
  Object.keys(errors).forEach((k) => delete errors[k]);
  if (!form.recipient.trim()) errors.recipient = 'Nama wajib diisi';
  if (!isValidPhone(form.phone)) errors.phone = 'Nomor tidak valid';
  if (!form.province.trim()) errors.province = 'Provinsi wajib diisi';
  if (!form.city.trim()) errors.city = 'Kota wajib diisi';
  if (!/^\d{5}$/.test(form.postal_code)) errors.postal_code = 'Kode pos 5 digit';
  if (form.detail.trim().length < 10) errors.detail = 'Alamat minimal 10 karakter';
  return Object.keys(errors).length === 0;
}

async function save() {
  if (!validate()) return;
  try {
    if (editing.value?.id) {
      await apiFetch(`/me/addresses/${editing.value.id}`, { method: 'PATCH', body: { ...form } });
    } else {
      await apiFetch('/me/addresses', { method: 'POST', body: { ...form } });
    }
    useToastStore().success('Alamat tersimpan');
    formOpen.value = false;
    await load();
  } catch (err) {
    if (err instanceof ApiError && err.errors) for (const [k, v] of Object.entries(err.errors)) errors[k] = v[0] ?? 'Tidak valid';
  }
}

async function remove(id: number) {
  try { await apiFetch(`/me/addresses/${id}`, { method: 'DELETE' }); useToastStore().info('Alamat dihapus'); await load(); } catch { useToastStore().error('Gagal menghapus'); }
}
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Alamat Saya" />

    <div class="p-3">
      <button class="tap mb-3 w-full rounded-full border-2 border-dashed border-line py-3 text-[14px] font-600 text-brand-teal" @click="openForm()">+ Tambah alamat baru</button>

      <div v-if="loading" class="space-y-2"><div v-for="i in 3" :key="i" class="shimmer h-24 rounded-md" /></div>

      <div v-else-if="!addresses.length" class="py-10 text-center text-[13px] text-muted">Belum ada alamat tersimpan.</div>

      <ul v-else class="space-y-2">
        <li v-for="a in addresses" :key="a.id" class="rounded-md bg-surface p-3 shadow-card">
          <div class="flex items-start justify-between">
            <div class="min-w-0">
              <span class="rounded-full bg-brand-yellow px-2 py-0.5 text-[11px] font-600">{{ a.label || 'Alamat' }}</span>
              <span v-if="a.is_default" class="ml-1 rounded-full bg-pastel-mint px-2 py-0.5 text-[11px] font-600">Utama</span>
              <p class="mt-1.5 text-[13px] font-600 text-ink">{{ a.recipient }} · {{ a.phone }}</p>
              <p class="text-[12px] text-muted">{{ a.detail }}, {{ a.district }}, {{ a.city }}, {{ a.province }} {{ a.postal_code }}</p>
            </div>
            <div class="flex shrink-0 gap-2">
              <button class="tap text-[12px] font-600 text-brand-teal" @click="openForm(a)">Ubah</button>
              <button class="tap text-[12px] font-600 text-danger" @click="remove(a.id!)">Hapus</button>
            </div>
          </div>
        </li>
      </ul>
    </div>

    <!-- Form sheet -->
    <BottomSheet v-model="formOpen" :title="editing ? 'Ubah Alamat' : 'Alamat Baru'">
      <form class="space-y-2" @submit.prevent="save">
        <input v-model="form.label" placeholder="Label (rumah/kantor)" class="w-full rounded-md border border-line px-3 py-2 text-[16px]" />
        <div>
          <input v-model="form.recipient" placeholder="Nama penerima" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="errors.recipient ? 'border-danger shake' : 'border-line'" />
          <p v-if="errors.recipient" class="mt-1 text-[11px] text-danger">{{ errors.recipient }}</p>
        </div>
        <div>
          <input v-model="form.phone" type="tel" placeholder="Nomor WhatsApp" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="errors.phone ? 'border-danger shake' : 'border-line'" />
          <p v-if="errors.phone" class="mt-1 text-[11px] text-danger">{{ errors.phone }}</p>
        </div>
        <div class="flex gap-2">
          <input v-model="form.province" placeholder="Provinsi" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="errors.province ? 'border-danger' : 'border-line'" />
          <input v-model="form.city" placeholder="Kota" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="errors.city ? 'border-danger' : 'border-line'" />
        </div>
        <div class="flex gap-2">
          <input v-model="form.district" placeholder="Kecamatan" class="w-full rounded-md border border-line px-3 py-2 text-[16px]" />
          <input v-model="form.postal_code" inputmode="numeric" placeholder="Kode pos" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="errors.postal_code ? 'border-danger shake' : 'border-line'" />
        </div>
        <p v-if="errors.postal_code" class="text-[11px] text-danger">{{ errors.postal_code }}</p>
        <div>
          <textarea v-model="form.detail" rows="2" placeholder="Alamat lengkap (min. 10 karakter)" class="w-full rounded-md border px-3 py-2 text-[16px]" :class="errors.detail ? 'border-danger shake' : 'border-line'" />
          <p v-if="errors.detail" class="mt-1 text-[11px] text-danger">{{ errors.detail }}</p>
        </div>
        <button type="submit" class="tap w-full rounded-full bg-brand-teal py-3 text-[14px] font-700 text-white">Simpan</button>
      </form>
    </BottomSheet>
  </div>
</template>
