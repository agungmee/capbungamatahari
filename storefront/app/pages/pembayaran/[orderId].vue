<script setup lang="ts">
import type { Order } from '@cbm/shared';
import { formatRupiah, PAYMENT_LABELS, formatDateTime } from '@cbm/shared';

/**
 * Halaman pembayaran.
 * Manual (transfer BCA / QRIS): nominal unik + kode pembayaran yang mudah
 * disalin, lalu pelanggan mengunggah bukti → admin memverifikasi.
 * Mayar (lama): tombol ke halaman Mayar + polling status.
 */
const route = useRoute();
const config = useRuntimeConfig();
const orderNumber = computed(() => String(route.params.orderId));

useHead({ title: 'Pembayaran — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const order = ref<Order | null>(null);
const loading = ref(true);
const paid = ref(false);
const confetti = ref<{ id: number; x: number; y: number; color: string; delay: number }[]>([]);
const reduced = ref(false);
const polling = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;
let verifyTimer: ReturnType<typeof setInterval> | null = null;

const PAID_STATUSES = ['dibayar', 'diproses', 'dikirim', 'selesai'];

async function load(showLoader = true) {
  if (showLoader) loading.value = true;
  try {
    // Endpoint publik dengan ownership check (Bearer pemilik atau X-Cart-Token tamu).
    const { data } = await apiFetch<{ order: Order }>(`/orders/${orderNumber.value}`);
    order.value = data.order;
    if (PAID_STATUSES.includes(data.order.status)) onPaid();
  } catch { order.value = null; } finally { loading.value = false; }
}

onMounted(() => {
  reduced.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  load();
});

function onPaid() {
  if (paid.value) return;
  paid.value = true;
  stopPoll();
  if (!reduced.value) spawnConfetti();
}

function spawnConfetti() {
  const colors = ['#3F6B4E', '#F9EBB8', '#FAE6D4', '#F4ECDC', '#3BA776'];
  confetti.value = Array.from({ length: 24 }, (_, i) => ({
    id: i,
    x: Math.random() * 100,
    y: -10 - Math.random() * 20,
    color: colors[i % colors.length],
    delay: Math.random() * 0.3,
  }));
  setTimeout(() => { confetti.value = []; }, 2500);
}

/* ---------- Batas waktu (jam:menit:detik) ---------- */
const secondsLeft = ref(0);
watchEffect(() => {
  if (!order.value?.expires_at) return;
  const target = new Date(order.value.expires_at).getTime();
  secondsLeft.value = Math.max(0, Math.floor((target - Date.now()) / 1000));
});
const countdown = computed(() => {
  const t = secondsLeft.value;
  const h = Math.floor(t / 3600);
  const m = Math.floor((t % 3600) / 60);
  const s = t % 60;
  return [h, m, s].map((n) => String(n).padStart(2, '0')).join(':');
});
let cdownTimer: ReturnType<typeof setInterval> | null = null;
onMounted(() => { cdownTimer = setInterval(() => { if (secondsLeft.value > 0) secondsLeft.value -= 1; }, 1000); });
onBeforeUnmount(() => {
  if (cdownTimer) clearInterval(cdownTimer);
  if (verifyTimer) clearInterval(verifyTimer);
  stopPoll();
});

/* ---------- Mayar (pesanan lama) ---------- */
function startPolling() {
  if (polling.value) return;
  polling.value = true;
  pollTimer = setInterval(async () => {
    await load(false);
    if (paid.value) stopPoll();
  }, 4000);
  setTimeout(stopPoll, 60000);
}
function stopPoll() {
  polling.value = false;
  if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
}

const instructions = computed(() => order.value?.payment?.instructions ?? null);
const methodLabel = computed(() => (order.value?.payment?.method ? PAYMENT_LABELS[order.value.payment.method] : '—'));
const isManual = computed(() => Boolean(instructions.value?.payment_code));
const verification = computed(() => instructions.value?.verification ?? null);
const vStatus = computed(() => verification.value?.status ?? 'pending');
const isClosed = computed(() => order.value && ['dibatalkan', 'kedaluwarsa'].includes(order.value.status));

// Menunggu verifikasi: cek status berkala selama halaman terbuka.
watch(vStatus, (st) => {
  if (verifyTimer) { clearInterval(verifyTimer); verifyTimer = null; }
  if (st === 'awaiting_verification' && import.meta.client) {
    verifyTimer = setInterval(() => load(false), 20000);
  }
});

/** Nominal/nomor tanpa titik & spasi — siap ditempel di aplikasi bank. */
const amountRaw = computed(() => String(instructions.value?.amount ?? order.value?.total ?? ''));
const accountRaw = computed(() => (instructions.value?.account_number ?? '').replace(/\D/g, ''));
const accountPretty = computed(() => accountRaw.value.replace(/(\d{4})(?=\d)/g, '$1 '));
const uniqueCode = computed(() => String(instructions.value?.unique_code ?? 0).padStart(3, '0'));
/** Rupiah dengan 3 digit terakhir (kode unik) bisa ditonjolkan. */
const amountParts = computed(() => {
  const full = formatRupiah(instructions.value?.amount ?? 0);
  return { head: full.slice(0, -3), tail: full.slice(-3) };
});
const deadline = computed(() => (order.value?.expires_at ? formatDateTime(order.value.expires_at) : ''));

const waHref = computed(() => {
  const code = instructions.value?.payment_code ?? '';
  const text = `Halo Cap Bunga Matahari, saya sudah membayar pesanan ${orderNumber.value} (kode ${code}) sebesar ${formatRupiah(instructions.value?.amount ?? 0)}.`;
  return `https://wa.me/${config.public.waNumber}?text=${encodeURIComponent(text)}`;
});

/* ---------- Unggah bukti ---------- */
const fileInput = ref<HTMLInputElement | null>(null);
const proofFile = ref<File | null>(null);
const proofPreview = ref<string | null>(null);
const senderName = ref('');
const uploading = ref(false);
const uploadError = ref('');
const showUploader = ref(false);

watch(order, (o) => {
  if (o && !senderName.value) senderName.value = verification.value?.sender_name ?? o.address?.recipient ?? '';
});

const canUpload = computed(() => order.value?.status === 'menunggu_pembayaran' && isManual.value);
const uploaderOpen = computed(() => canUpload.value && (vStatus.value !== 'awaiting_verification' || showUploader.value));

function pickFile(e: Event) {
  const input = e.target as HTMLInputElement;
  const file = input.files?.[0] ?? null;
  uploadError.value = '';
  if (!file) return;
  if (file.size > 5 * 1024 * 1024) {
    uploadError.value = 'Ukuran bukti maksimal 5 MB.';
    input.value = '';
    return;
  }
  proofFile.value = file;
  if (proofPreview.value) URL.revokeObjectURL(proofPreview.value);
  proofPreview.value = file.type.startsWith('image/') ? URL.createObjectURL(file) : null;
}

function clearFile() {
  proofFile.value = null;
  if (proofPreview.value) URL.revokeObjectURL(proofPreview.value);
  proofPreview.value = null;
  if (fileInput.value) fileInput.value.value = '';
}

async function submitProof() {
  if (!proofFile.value) {
    uploadError.value = 'Pilih foto/screenshot bukti pembayaran dulu.';
    return;
  }
  uploading.value = true;
  uploadError.value = '';
  try {
    const fd = new FormData();
    fd.append('file', proofFile.value);
    if (senderName.value.trim()) fd.append('sender_name', senderName.value.trim());
    const { data } = await apiFetch<{ order: Order }>(`/orders/${orderNumber.value}/payment-proof`, { method: 'POST', body: fd });
    order.value = data.order;
    clearFile();
    showUploader.value = false;
    useToastStore().success('Bukti terkirim. Admin akan segera memverifikasi.');
    track('payment_proof_uploaded', { method: order.value.payment?.method });
  } catch (e) {
    uploadError.value = e instanceof ApiError
      ? (Object.values(e.errors)[0]?.[0] ?? e.message)
      : 'Gagal mengunggah bukti. Coba lagi.';
  } finally {
    uploading.value = false;
  }
}

/* ---------- Simulasi (hanya pengembangan) ---------- */
const isDev = import.meta.dev;
async function simulate() {
  try {
    await apiFetch(`/orders/${orderNumber.value}/simulate-payment`, { method: 'POST' });
    await load(false);
    onPaid();
  } catch { useToastStore().error('Gagal simulasi'); }
}
</script>

<template>
  <div class="pb-28">
    <AppHeader back title="Pembayaran" />

    <!-- Confetti -->
    <div v-if="confetti.length" class="pointer-events-none fixed inset-0 z-40 overflow-hidden">
      <span
        v-for="c in confetti"
        :key="c.id"
        class="absolute h-2 w-2 rounded-sm"
        :style="{ left: `${c.x}%`, top: `${c.y}%`, backgroundColor: c.color, animation: `confetti 2.2s ease-in ${c.delay}s forwards` }"
      />
    </div>

    <div v-if="loading" class="space-y-3 p-3"><div class="shimmer h-28 rounded-2xl" /><div class="shimmer h-56 rounded-2xl" /></div>

    <template v-else-if="order">
      <!-- Lunas -->
      <div v-if="paid" class="flex flex-col items-center gap-3 px-6 py-10 text-center">
        <svg width="96" height="96" viewBox="0 0 52 52" aria-hidden="true">
          <circle cx="26" cy="26" r="24" fill="none" stroke="#3BA776" stroke-width="3" class="check-circle" />
          <path d="M15 27l8 8 15-16" fill="none" stroke="#3BA776" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" class="check-mark" />
        </svg>
        <h2 class="heading-font text-[20px] font-700 text-ink">Pembayaran terverifikasi!</h2>
        <p class="text-[14px] text-muted">Terima kasih. Pesanan kamu sedang kami siapkan.</p>
        <p class="text-[13px] text-muted">Nomor pesanan: <span class="font-700 text-ink">{{ order.order_number }}</span></p>
        <NuxtLink :to="`/pesanan/${order.order_number}`" class="tap mt-2 rounded-full bg-brand-teal px-6 py-3 text-[14px] font-700 text-white">Lihat Pesanan</NuxtLink>
      </div>

      <!-- Kedaluwarsa / dibatalkan -->
      <div v-else-if="isClosed" class="p-3">
        <div class="rounded-2xl border border-line bg-surface p-5 text-center shadow-card">
          <p class="heading-font text-[17px] font-700 text-ink">Pesanan {{ order.status === 'kedaluwarsa' ? 'kedaluwarsa' : 'dibatalkan' }}</p>
          <p class="mt-1 text-[13px] text-muted">Pembayaran untuk pesanan ini tidak lagi diterima. Jika kamu sudah terlanjur membayar, hubungi kami lewat WhatsApp.</p>
          <a :href="waHref" target="_blank" rel="noopener" class="tap mt-4 inline-flex rounded-full bg-[#25D366] px-5 py-2.5 text-[13px] font-700 text-white">Hubungi WhatsApp</a>
        </div>
      </div>

      <!-- ================= Manual: BCA / QRIS ================= -->
      <div v-else-if="isManual && instructions" class="mx-auto max-w-xl space-y-3 p-3">
        <!-- Status -->
        <div v-if="vStatus === 'awaiting_verification'" class="flex gap-3 rounded-2xl bg-pastel-mint p-4">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-brand-teal">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
          </span>
          <div class="min-w-0">
            <p class="text-[14px] font-700 text-ink">Bukti diterima — menunggu verifikasi</p>
            <p class="mt-0.5 text-[12.5px] leading-relaxed text-ink/75">
              Admin sedang mengecek dana masuk. Halaman ini akan diperbarui otomatis.
              <span v-if="verification?.proof_uploaded_at" class="block text-muted">Dikirim {{ formatDateTime(verification.proof_uploaded_at) }}</span>
            </p>
          </div>
        </div>
        <div v-else-if="vStatus === 'rejected'" class="flex gap-3 rounded-2xl border border-danger/30 bg-danger/5 p-4">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-danger">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 8v5M12 16h.01" /></svg>
          </span>
          <div class="min-w-0">
            <p class="text-[14px] font-700 text-ink">Bukti belum bisa diverifikasi</p>
            <p v-if="verification?.note" class="mt-0.5 text-[13px] text-ink/80">“{{ verification.note }}”</p>
            <p class="mt-1 text-[12.5px] text-muted">Silakan periksa lalu unggah ulang bukti pembayaran di bawah.</p>
          </div>
        </div>
        <div v-else class="flex items-center justify-between gap-3 rounded-2xl bg-brand-yellow p-4">
          <div>
            <p class="text-[12.5px] font-600 text-ink/80">Bayar sebelum</p>
            <p class="text-[13px] font-700 text-ink">{{ deadline }}</p>
          </div>
          <p class="heading-font text-[22px] font-700 text-brand-teal-dark tabular-nums" aria-label="Sisa waktu">{{ countdown }}</p>
        </div>

        <!-- Nominal + kode -->
        <section class="rounded-2xl border border-line/80 bg-surface p-4 shadow-card" aria-label="Nominal pembayaran">
          <p class="text-[12.5px] text-muted">Total yang harus dibayar</p>
          <div class="mt-1 flex items-center justify-between gap-3">
            <p class="heading-font text-[28px] leading-none font-700 text-ink tabular-nums">
              {{ amountParts.head }}<span class="rounded-md bg-brand-yellow px-1 text-brand-teal-dark">{{ amountParts.tail }}</span>
            </p>
            <CopyButton :value="amountRaw" label="Salin" />
          </div>
          <p class="mt-2.5 rounded-xl bg-bg px-3 py-2 text-[12px] leading-relaxed text-muted-strong">
            Transfer <b class="text-ink">tepat sampai 3 digit terakhir</b>. Total pesanan {{ formatRupiah(instructions.base_amount ?? order.total) }}
            + kode unik <b class="text-ink">{{ uniqueCode }}</b> agar pembayaranmu langsung dikenali.
          </p>

          <div class="mt-3 flex items-center justify-between gap-3 border-t border-line pt-3">
            <div class="min-w-0">
              <p class="text-[12px] text-muted">Kode pembayaran <span class="text-muted">· tulis di berita transfer</span></p>
              <p class="heading-font text-[18px] font-700 tracking-wider text-ink">{{ instructions.payment_code }}</p>
            </div>
            <CopyButton :value="instructions.payment_code ?? ''" />
          </div>
        </section>

        <!-- Tujuan: BCA -->
        <section v-if="instructions.kind === 'bank'" class="rounded-2xl border border-line/80 bg-surface p-4 shadow-card" aria-label="Rekening tujuan">
          <div class="flex items-center justify-between">
            <p class="text-[13px] font-700 text-ink">Transfer ke rekening</p>
            <img src="/payment/bca.png" alt="Bank BCA" class="h-6 w-auto" width="76" height="24" />
          </div>
          <div class="mt-3 flex items-center justify-between gap-3 rounded-xl bg-bg p-3">
            <div class="min-w-0">
              <p class="text-[12px] text-muted">Nomor rekening {{ instructions.bank }}</p>
              <p class="heading-font text-[20px] font-700 tracking-wide text-ink tabular-nums">{{ accountPretty }}</p>
              <p class="mt-0.5 text-[12.5px] text-ink/80">a.n. <b>{{ instructions.account_name }}</b></p>
            </div>
            <CopyButton :value="accountRaw" />
          </div>
        </section>

        <!-- Tujuan: QRIS -->
        <section v-else-if="instructions.kind === 'qris'" class="rounded-2xl border border-line/80 bg-surface p-4 shadow-card" aria-label="Kode QRIS">
          <div class="flex items-center justify-between">
            <p class="text-[13px] font-700 text-ink">Scan QRIS</p>
            <img src="/payment/qris.png" alt="QRIS" class="h-6 w-auto" width="55" height="24" />
          </div>
          <p v-if="instructions.merchant_name" class="mt-1 text-[12px] text-muted">Merchant: <b class="text-ink">{{ instructions.merchant_name }}</b></p>
          <div v-if="instructions.qr_image" class="mt-3 overflow-hidden rounded-xl border border-line bg-white">
            <img :src="instructions.qr_image" alt="Kode QRIS Cap Bunga Matahari" class="mx-auto w-full max-w-[340px]" />
          </div>
          <p v-else class="mt-3 rounded-xl bg-bg p-3 text-[13px] text-muted">Kode QRIS belum tersedia — hubungi kami lewat WhatsApp.</p>
          <a
            v-if="instructions.qr_image"
            :href="instructions.qr_image"
            :download="`QRIS-${order.order_number}.jpg`"
            target="_blank"
            rel="noopener"
            class="tap mt-3 flex items-center justify-center gap-2 rounded-full border border-line py-2.5 text-[13px] font-700 text-ink"
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14" /></svg>
            Simpan gambar QRIS
          </a>
        </section>

        <!-- Langkah -->
        <details class="group rounded-2xl border border-line/80 bg-surface p-4 shadow-card" :open="vStatus === 'pending'">
          <summary class="flex cursor-pointer list-none items-center justify-between text-[13px] font-700 text-ink">
            Cara bayar
            <svg class="transition-transform group-open:rotate-180" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
          </summary>
          <ol class="mt-3 space-y-2">
            <li v-for="(s, i) in instructions.steps" :key="i" class="flex gap-2.5 text-[13px] leading-relaxed text-ink/80">
              <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-pastel-mint text-[11px] font-700 text-brand-teal-dark">{{ i + 1 }}</span>
              <span>{{ s }}</span>
            </li>
          </ol>
        </details>

        <!-- Unggah bukti -->
        <section v-if="canUpload" class="rounded-2xl border border-line/80 bg-surface p-4 shadow-card" aria-label="Unggah bukti pembayaran">
          <div class="flex items-center justify-between gap-3">
            <p class="text-[13px] font-700 text-ink">Bukti pembayaran</p>
            <button
              v-if="vStatus === 'awaiting_verification' && !showUploader"
              type="button"
              class="text-[12px] font-600 text-brand-teal underline-offset-2 hover:underline"
              @click="showUploader = true"
            >Ganti bukti</button>
          </div>

          <p v-if="vStatus === 'awaiting_verification' && !showUploader" class="mt-2 flex items-center gap-2 text-[13px] text-ink/80">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#3BA776" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>
            Bukti terkirim{{ verification?.sender_name ? ` · a.n. ${verification.sender_name}` : '' }}.
          </p>

          <div v-if="uploaderOpen" class="mt-3 space-y-3">
            <label
              class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-line bg-bg p-4 text-center transition-colors hover:border-brand-teal"
              :class="proofFile ? 'border-brand-teal/60' : ''"
            >
              <input ref="fileInput" type="file" accept="image/*,application/pdf" class="sr-only" @change="pickFile" />
              <img v-if="proofPreview" :src="proofPreview" alt="Pratinjau bukti" class="max-h-56 rounded-lg object-contain" />
              <template v-else-if="proofFile">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-brand-teal" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z" /><path d="M14 3v6h6" /></svg>
                <span class="text-[13px] font-600 text-ink">{{ proofFile.name }}</span>
              </template>
              <template v-else>
                <span class="flex h-11 w-11 items-center justify-center rounded-full bg-pastel-mint text-brand-teal">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M5 20h14" /></svg>
                </span>
                <span class="text-[13px] font-600 text-ink">Pilih foto / screenshot bukti</span>
                <span class="text-[11.5px] text-muted">JPG, PNG, HEIC, atau PDF · maks. 5 MB</span>
              </template>
              <span v-if="proofFile" class="text-[12px] font-600 text-brand-teal">Ganti berkas</span>
            </label>

            <div>
              <label for="sender" class="text-[12px] font-600 text-ink">Nama pengirim / pemilik rekening</label>
              <input
                id="sender"
                v-model="senderName"
                maxlength="100"
                placeholder="Sesuai nama di rekening atau e-wallet"
                class="mt-1 w-full rounded-xl border border-line bg-white px-3 py-2.5 text-[16px] focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
              />
            </div>

            <p v-if="uploadError" class="text-[12px] text-danger" role="alert">{{ uploadError }}</p>

            <div class="flex gap-2">
              <button
                v-if="showUploader"
                type="button"
                class="tap rounded-full border border-line px-4 py-3 text-[14px] font-600 text-ink"
                @click="showUploader = false; clearFile()"
              >Batal</button>
              <button
                type="button"
                class="tap flex-1 rounded-full bg-brand-teal py-3 text-[15px] font-700 text-white active:bg-brand-teal-dark disabled:opacity-60"
                :disabled="uploading || !proofFile"
                @click="submitProof"
              >{{ uploading ? 'Mengunggah…' : 'Kirim Bukti Pembayaran' }}</button>
            </div>
          </div>
        </section>

        <!-- Info pesanan -->
        <div class="flex items-center justify-between gap-3 rounded-2xl border border-line/80 bg-surface p-4 shadow-card">
          <div class="min-w-0">
            <p class="text-[12px] text-muted">Nomor pesanan · {{ methodLabel }}</p>
            <p class="text-[14px] font-700 text-ink">{{ order.order_number }}</p>
            <p class="text-[11.5px] text-muted">Dibuat {{ formatDateTime(order.created_at) }}</p>
          </div>
          <NuxtLink :to="`/pesanan/${order.order_number}`" class="tap shrink-0 rounded-full border border-line px-3 py-1.5 text-[12px] font-600 text-ink">Detail</NuxtLink>
        </div>

        <a :href="waHref" target="_blank" rel="noopener" class="tap flex items-center justify-center gap-2 rounded-full border border-[#25D366] py-3 text-[13px] font-700 text-[#128C4A]" @click="track('click_whatsapp', { location: 'payment' })">
          Butuh bantuan? Chat WhatsApp
        </a>

        <button v-if="isDev" class="tap w-full rounded-full border border-dashed border-line py-3 text-[13px] font-600 text-muted" @click="simulate">Simulasi pembayaran (dev)</button>
      </div>

      <!-- ================= Non-manual (Mayar / lama) ================= -->
      <div v-else class="space-y-3 p-3">
        <div class="rounded-2xl bg-brand-yellow p-3">
          <p class="text-[13px] font-600 text-ink">Selesaikan pembayaran dalam</p>
          <p class="heading-font text-[24px] font-700 text-brand-teal-dark tabular-nums">{{ countdown }}</p>
        </div>
        <div class="rounded-2xl bg-surface p-4 shadow-card">
          <p class="text-[13px] text-muted">{{ methodLabel }}</p>
          <p class="heading-font text-[22px] font-700 text-brand-teal">{{ formatRupiah(instructions?.amount ?? order.total) }}</p>
          <div v-if="instructions?.account_number" class="mt-3 flex items-center justify-between rounded-xl border border-line p-3">
            <div><p class="text-[11px] text-muted">Rekening {{ instructions.bank }} a.n. {{ instructions.account_name }}</p><p class="heading-font text-[16px] font-700 text-ink tabular-nums">{{ instructions.account_number }}</p></div>
            <CopyButton :value="instructions.account_number" />
          </div>
          <ol v-if="instructions?.steps?.length" class="mt-4 list-decimal space-y-1.5 pl-5 text-[13px] text-muted">
            <li v-for="(s, i) in instructions.steps" :key="i">{{ s }}</li>
          </ol>
        </div>
        <a
          v-if="instructions?.kind === 'mayar' && instructions.checkout_url"
          :href="instructions.checkout_url"
          target="_blank"
          rel="noopener"
          class="tap flex w-full items-center justify-center gap-2 rounded-full bg-brand-teal py-3.5 text-[15px] font-700 text-white"
          @click="startPolling"
        >Bayar Sekarang via Mayar</a>
        <a :href="waHref" target="_blank" rel="noopener" class="tap flex items-center justify-center rounded-full border border-[#25D366] py-3 text-[13px] font-700 text-[#128C4A]">Butuh bantuan? Chat WhatsApp</a>
        <p v-if="polling" class="text-center text-[12px] text-muted">Menunggu konfirmasi…</p>
      </div>
    </template>

    <EmptyState v-else icon="box" title="Pesanan tidak ditemukan" action-label="Ke beranda" action-to="/" />
  </div>
</template>

<style scoped>
.check-circle { stroke-dasharray: 160; stroke-dashoffset: 160; animation: draw 600ms ease forwards; }
.check-mark { stroke-dasharray: 50; stroke-dashoffset: 50; animation: draw 500ms ease 400ms forwards; }
@keyframes draw { to { stroke-dashoffset: 0; } }
@media (prefers-reduced-motion: reduce) {
  .check-circle, .check-mark { animation: none; stroke-dashoffset: 0; }
}
@keyframes confetti {
  0% { transform: translateY(0) rotate(0); opacity: 1; }
  100% { transform: translateY(70vh) rotate(540deg); opacity: 0; }
}
</style>
