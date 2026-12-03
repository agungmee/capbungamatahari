<script setup lang="ts">
import type { Order } from '@cbm/shared';
import { formatRupiah, PAYMENT_LABELS, formatDateTime } from '@cbm/shared';

const route = useRoute();
const orderNumber = computed(() => String(route.params.orderId));

useHead({ title: 'Instruksi Pembayaran — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const order = ref<Order | null>(null);
const loading = ref(true);
const paid = ref(false);
const confetti = ref<{ id: number; x: number; y: number; color: string; delay: number }[]>([]);
const reduced = ref(false);
const polling = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

async function load(showLoader = true) {
  if (showLoader) loading.value = true;
  try {
    // Endpoint publik dengan ownership check (Bearer pemilik atau X-Cart-Token tamu).
    const { data } = await apiFetch<{ order: Order }>(`/orders/${orderNumber.value}`);
    const o = data.order;
    order.value = o;
    if (o.status === 'dibayar' || o.status === 'diproses' || o.status === 'dikirim' || o.status === 'selesai') {
      onPaid();
    }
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
  const colors = ['#6B4226', '#F5C542', '#F5D9C0', '#ECD9C1', '#3BA776'];
  confetti.value = Array.from({ length: 24 }, (_, i) => ({
    id: i,
    x: Math.random() * 100,
    y: -10 - Math.random() * 20,
    color: colors[i % colors.length],
    delay: Math.random() * 0.3,
  }));
  setTimeout(() => { confetti.value = []; }, 2500);
}

const secondsLeft = ref(0);
watchEffect(() => {
  if (!order.value?.expires_at) return;
  const target = new Date(order.value.expires_at).getTime();
  const tick = () => { secondsLeft.value = Math.max(0, Math.floor((target - Date.now()) / 1000)); };
  tick();
});
const countdown = computed(() => {
  const m = Math.floor(secondsLeft.value / 60);
  const s = secondsLeft.value % 60;
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
});
// countdown ticker
let cdownTimer: ReturnType<typeof setInterval> | null = null;
onMounted(() => { cdownTimer = setInterval(() => { if (secondsLeft.value > 0) secondsLeft.value -= 1; }, 1000); });
onBeforeUnmount(() => { if (cdownTimer) clearInterval(cdownTimer); stopPoll(); });

async function startPolling() {
  if (polling.value) return;
  polling.value = true;
  pollTimer = setInterval(async () => {
    await load(false);
    if (paid.value) stopPoll();
  }, 4000);
  // berhenti setelah 60 detik
  setTimeout(stopPoll, 60000);
}
function stopPoll() {
  polling.value = false;
  if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
}

// Simulasi pembayaran (lokal/QA) — endpoint manual gateway non-produksi
async function simulate() {
  try {
    await apiFetch(`/orders/${orderNumber.value}/simulate-payment`, { method: 'POST' });
    await load(false);
    onPaid();
  } catch { useToastStore().error('Gagal simulasi'); }
}

async function markPaid() {
  await load(false);
  if (order.value?.status === 'dibayar') { onPaid(); return; }
  useToastStore().info('Menunggu konfirmasi pembayaran…');
  startPolling();
}

const instructions = computed(() => order.value?.payment?.instructions ?? null);
const methodLabel = computed(() => (order.value?.payment?.method ? PAYMENT_LABELS[order.value.payment.method] : '—'));
</script>

<template>
  <div class="pb-24">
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

    <div v-if="loading" class="space-y-3 p-3"><div class="shimmer h-40 rounded-md" /><div class="shimmer h-24 rounded-md" /></div>

    <template v-else-if="order">
      <!-- Sukses -->
      <div v-if="paid" class="flex flex-col items-center gap-3 px-6 py-10 text-center">
        <svg width="96" height="96" viewBox="0 0 52 52" aria-hidden="true">
          <circle cx="26" cy="26" r="24" fill="none" stroke="#3BA776" stroke-width="3" class="check-circle" />
          <path d="M15 27l8 8 15-16" fill="none" stroke="#3BA776" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" class="check-mark" />
        </svg>
        <h2 class="heading-font text-[20px] font-700 text-ink">Pembayaran berhasil!</h2>
        <p class="text-[14px] text-muted">Terima kasih. Pesanan Anda sedang kami proses.</p>
        <p class="text-[13px] text-muted">Nomor pesanan: <span class="font-700 text-ink">{{ order.order_number }}</span></p>
        <NuxtLink :to="`/pesanan/${order.order_number}`" class="tap mt-2 rounded-full bg-brand-teal px-6 py-3 text-[14px] font-700 text-white">Lihat Pesanan</NuxtLink>
      </div>

      <!-- Instruksi -->
      <div v-else class="space-y-3 p-3">
        <div class="rounded-md bg-brand-yellow/40 p-3">
          <p class="text-[13px] font-600 text-ink">Selesaikan pembayaran dalam</p>
          <p class="heading-font text-[24px] font-700 text-brand-teal-dark tabular-nums">{{ countdown }}</p>
        </div>

        <div class="rounded-md bg-surface p-4 shadow-card">
          <p class="text-[13px] text-muted">{{ methodLabel }}</p>
          <p class="heading-font text-[22px] font-700 text-brand-teal">{{ formatRupiah(instructions?.amount ?? order.total) }}</p>

          <div v-if="instructions?.kind === 'qris' && instructions.qr_image" class="mt-3 flex justify-center">
            <img :src="instructions.qr_image" alt="QRIS" class="h-48 w-48 rounded-md object-contain" />
          </div>

          <div v-if="instructions?.va_number" class="mt-3 flex items-center justify-between rounded-md border border-line p-3">
            <div><p class="text-[11px] text-muted">Nomor VA {{ instructions.bank }}</p><p class="heading-font text-[16px] font-700 text-ink tabular-nums">{{ instructions.va_number }}</p></div>
            <CopyButton :value="instructions.va_number" />
          </div>

          <div v-if="instructions?.account_number" class="mt-3 flex items-center justify-between rounded-md border border-line p-3">
            <div><p class="text-[11px] text-muted">Rekening {{ instructions.bank }} a.n. {{ instructions.account_name }}</p><p class="heading-font text-[16px] font-700 text-ink tabular-nums">{{ instructions.account_number }}</p></div>
            <CopyButton :value="instructions.account_number" />
          </div>

          <ol v-if="instructions?.steps?.length" class="mt-4 list-decimal space-y-1.5 pl-5 text-[13px] text-muted">
            <li v-for="(s, i) in instructions.steps" :key="i">{{ s }}</li>
          </ol>
        </div>

        <!-- Mayar: buka halaman pembayaran Mayar (tab baru) + polling status otomatis -->
        <a
          v-if="instructions?.kind === 'mayar' && instructions.checkout_url"
          :href="instructions.checkout_url"
          target="_blank"
          rel="noopener"
          class="tap flex w-full items-center justify-center gap-2 rounded-full bg-brand-teal py-3.5 text-[15px] font-700 text-white"
          @click="startPolling"
        >
          Bayar Sekarang via Mayar
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7" /><path d="M8 7h9v9" /></svg>
        </a>

        <div class="rounded-md bg-surface p-3 shadow-card">
          <p class="text-[12px] text-muted">Dibuat {{ formatDateTime(order.created_at) }}</p>
          <p class="mt-1 text-[12px] text-muted">Nomor pesanan: <span class="font-600 text-ink">{{ order.order_number }}</span></p>
        </div>

        <div class="space-y-2">
          <button v-if="instructions?.kind !== 'mayar'" class="tap w-full rounded-full bg-brand-teal py-3 text-[15px] font-700 text-white" @click="markPaid">Saya sudah bayar</button>
          <button class="tap w-full rounded-full border border-line py-3 text-[14px] font-600 text-ink" @click="simulate">Simulasi pembayaran (demo)</button>
          <p v-if="polling" class="text-center text-[12px] text-muted">Menunggu konfirmasi…</p>
        </div>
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
