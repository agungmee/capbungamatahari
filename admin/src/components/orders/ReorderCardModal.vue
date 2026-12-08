<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';

import type { AdminSettings } from '@/api/admin-types';
import { apiGet, assetUrl } from '@/api/client';
import FormField from '@/components/ui/FormField.vue';
import UiModal from '@/components/ui/UiModal.vue';
import { printElement } from '@/utils/print';
import { qrSvg, storefrontHost, storefrontUrl } from '@/utils/qr';

/**
 * Kartu "belanja lagi di website" (seukuran kartu nama 90×55 mm) untuk
 * diselipkan/ditempel di paket pesanan marketplace (Shopee dll.).
 * QR menuju website dengan penanda sumber agar kunjungan bisa dilacak.
 */
const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();

type Format = 'a4' | 'thermal';
const STORAGE_KEY = 'cbm-reorder-card';

const form = reactive({
  format: 'a4' as Format,
  headline: 'Terima kasih sudah berbelanja!',
  message: 'Pesan lagi langsung di website resmi kami — lebih hemat & cepat.',
  voucher: '',
  voucherNote: 'Pakai kode ini saat checkout',
  source: 'shopee',
});

// Ingat isi kartu terakhir (per browser).
try {
  Object.assign(form, JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}'));
} catch {
  /* abaikan */
}
watch(form, () => localStorage.setItem(STORAGE_KEY, JSON.stringify(form)), { deep: true });

const store = ref<AdminSettings | null>(null);
const logoOk = ref(true);
const qr = ref('');

const host = storefrontHost();
const storeName = computed(() => store.value?.store_name || 'Cap Bunga Matahari');
const whatsapp = computed(() => {
  const raw = (store.value?.whatsapp_number ?? '').replace(/\D/g, '');
  if (!raw) return '';
  return raw.startsWith('62') ? `0${raw.slice(2)}` : raw;
});

/** A4: 2 kolom × 5 baris = 10 kartu; thermal 100×150: 2 kartu. */
const count = computed(() => (form.format === 'a4' ? 10 : 2));

async function buildQr() {
  const source = form.source.trim().toLowerCase().replace(/[^a-z0-9_-]+/g, '-') || 'kartu';
  try {
    qr.value = await qrSvg(
      storefrontUrl('/', { utm_source: source, utm_medium: 'kartu', utm_campaign: 'reorder' }),
    );
  } catch {
    qr.value = '';
  }
}

watch(
  () => props.open,
  async (open) => {
    if (!open) return;
    buildQr();
    if (!store.value) {
      try {
        store.value = (await apiGet<AdminSettings>('/admin/settings')).data;
      } catch {
        // Tanpa akses pengaturan — kartu tetap pakai nama bawaan.
      }
    }
  },
);
watch(() => form.source, buildQr);

const sheetEl = ref<HTMLElement | null>(null);
function cetak() {
  if (!sheetEl.value) return;
  printElement(sheetEl.value, form.format === 'a4' ? 'A4' : '100mm 150mm');
}
</script>

<template>
  <UiModal :open="open" title="Kartu Belanja Lagi (untuk paket marketplace)" size="lg" @close="emit('close')">
    <div class="grid gap-4 md:grid-cols-[1fr_auto]">
      <div class="space-y-3">
        <FormField label="Ukuran kertas">
          <select v-model="form.format" class="select">
            <option value="a4">A4 — 10 kartu nama 90×55 mm (potong)</option>
            <option value="thermal">Printer label 100×150 — 2 kartu per lembar</option>
          </select>
        </FormField>
        <FormField label="Judul">
          <input v-model="form.headline" class="input" maxlength="40" />
        </FormField>
        <FormField label="Pesan">
          <textarea v-model="form.message" class="input" rows="2" maxlength="90"></textarea>
        </FormField>
        <div class="grid grid-cols-2 gap-3">
          <FormField label="Kode voucher (opsional)">
            <input v-model="form.voucher" class="input uppercase" maxlength="20" placeholder="mis. BALIKLAGI" />
          </FormField>
          <FormField label="Keterangan voucher">
            <input v-model="form.voucherNote" class="input" maxlength="40" />
          </FormField>
        </div>
        <FormField label="Sumber (untuk laporan kunjungan)">
          <input v-model="form.source" class="input" maxlength="20" placeholder="shopee" />
        </FormField>
        <p class="text-xs text-muted">
          Kode voucher harus sudah dibuat di menu Voucher. Saat cetak, atur skala 100% dan margin
          “None/Tidak ada”.
        </p>
      </div>

      <!-- Pratinjau satu kartu -->
      <div class="flex flex-col items-center gap-2">
        <p class="text-xs font-medium text-muted">Pratinjau</p>
        <div class="rounded border border-line shadow-sm">
          <div class="reorder-card" :class="{ mono: form.format === 'thermal' }">
            <div class="rc-left">
              <img
                v-if="logoOk && store?.store_logo_url"
                :src="assetUrl(store.store_logo_url)"
                alt=""
                class="rc-logo"
                @error="logoOk = false"
              />
              <p v-else class="rc-brand">{{ storeName }}</p>
              <p class="rc-headline">{{ form.headline }}</p>
              <p class="rc-message">{{ form.message }}</p>
              <div v-if="form.voucher" class="rc-voucher">
                <span class="rc-code">{{ form.voucher.toUpperCase() }}</span>
                <span class="rc-note">{{ form.voucherNote }}</span>
              </div>
              <div class="rc-contact">
                <p class="rc-host">{{ host }}</p>
                <p v-if="whatsapp">WA {{ whatsapp }}</p>
              </div>
            </div>
            <div class="rc-right">
              <div class="rc-qr" v-html="qr"></div>
              <p class="rc-scan">Scan untuk belanja</p>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Lembar cetak (tersembunyi; disalin ke akar cetak saat Cetak) -->
    <div class="hidden">
      <div ref="sheetEl" class="reorder-sheet" :class="form.format">
        <div v-for="n in count" :key="n" class="reorder-card" :class="{ mono: form.format === 'thermal' }">
          <div class="rc-left">
            <img
              v-if="logoOk && store?.store_logo_url"
              :src="assetUrl(store.store_logo_url)"
              alt=""
              class="rc-logo"
            />
            <p v-else class="rc-brand">{{ storeName }}</p>
            <p class="rc-headline">{{ form.headline }}</p>
            <p class="rc-message">{{ form.message }}</p>
            <div v-if="form.voucher" class="rc-voucher">
              <span class="rc-code">{{ form.voucher.toUpperCase() }}</span>
              <span class="rc-note">{{ form.voucherNote }}</span>
            </div>
            <div class="rc-contact">
              <p class="rc-host">{{ host }}</p>
              <p v-if="whatsapp">WA {{ whatsapp }}</p>
            </div>
          </div>
          <div class="rc-right">
            <div class="rc-qr" v-html="qr"></div>
            <p class="rc-scan">Scan untuk belanja</p>
          </div>
        </div>
      </div>
    </div>

    <template #footer>
      <button type="button" class="btn btn-outline" @click="emit('close')">Tutup</button>
      <button type="button" class="btn btn-primary" :disabled="!qr" @click="cetak">
        Cetak {{ count }} kartu
      </button>
    </template>
  </UiModal>
</template>

<style>
/* Kartu nama 90×55 mm — gaya global agar ikut pada salinan cetak. */
.reorder-card {
  box-sizing: border-box;
  display: flex;
  gap: 3mm;
  width: 90mm;
  height: 55mm;
  padding: 4mm;
  overflow: hidden;
  background: #fffaf0;
  color: #1f2a22;
  border-left: 3mm solid #3f6b4e;
  font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  line-height: 1.2;
}
.reorder-card.mono {
  background: #fff;
  color: #000;
  border-left-color: #000;
}
.reorder-card p {
  margin: 0;
}
.rc-left {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
}
.rc-logo {
  height: 9mm;
  width: auto;
  max-width: 40mm;
  object-fit: contain;
  object-position: left;
}
.rc-brand {
  font-size: 9pt;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: #3f6b4e;
}
.mono .rc-brand {
  color: #000;
}
.rc-headline {
  margin-top: 1.8mm !important;
  font-size: 9.5pt;
  font-weight: 800;
}
.rc-message {
  margin-top: 1mm !important;
  font-size: 7pt;
}
.rc-voucher {
  margin-top: 1.5mm;
  display: flex;
  flex-direction: column;
  align-self: flex-start;
  border: 0.35mm dashed currentColor;
  border-radius: 1.5mm;
  padding: 0.8mm 2mm;
}
.rc-code {
  font-family: ui-monospace, monospace;
  font-size: 9.5pt;
  font-weight: 800;
  letter-spacing: 0.06em;
}
.rc-note {
  font-size: 5.5pt;
}
.rc-contact {
  margin-top: auto;
  font-size: 6.5pt;
}
.rc-host {
  font-size: 8.5pt;
  font-weight: 800;
  color: #3f6b4e;
}
.mono .rc-host {
  color: #000;
}
.rc-right {
  display: flex;
  width: 27mm;
  flex-shrink: 0;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}
.rc-qr {
  width: 27mm;
  height: 27mm;
  background: #fff;
}
.rc-qr svg {
  display: block;
  width: 100%;
  height: 100%;
}
.rc-scan {
  margin-top: 1.5mm !important;
  font-size: 6pt;
  font-weight: 700;
  text-align: center;
}

/* Lembar cetak */
.reorder-sheet.a4 {
  box-sizing: border-box;
  display: grid;
  grid-template-columns: repeat(2, 90mm);
  grid-auto-rows: 55mm;
  justify-content: center;
  align-content: start;
  width: 210mm;
  padding-top: 11mm;
}
.reorder-sheet.a4 .reorder-card {
  outline: 0.2mm dashed #bbb;
  outline-offset: -0.1mm;
}
.reorder-sheet.thermal {
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-evenly;
  width: 100mm;
  height: 150mm;
  overflow: hidden;
}
.reorder-sheet.thermal .reorder-card {
  outline: 0.2mm dashed #000;
}
</style>
