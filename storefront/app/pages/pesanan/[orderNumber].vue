<script setup lang="ts">
import type { Order } from '@cbm/shared';
import { formatRupiah, formatDateTime, ORDER_STATUS_LABELS, ORDER_STATUS_FLOW } from '@cbm/shared';

const route = useRoute();
const orderNumber = computed(() => String(route.params.orderNumber));
const config = useRuntimeConfig();

useHead({ title: computed(() => `Pesanan ${orderNumber.value} — Cap Bunga Matahari`), meta: [{ name: 'robots', content: 'noindex' }] });

const order = ref<Order | null>(null);
const loading = ref(true);

onMounted(load);
async function load() {
  try {
    const { data } = await apiFetch<Order>(`/me/orders/${orderNumber.value}`);
    order.value = data;
  } catch {
    // Tamu: endpoint publik dengan ownership check via X-Cart-Token
    // (pola sama halaman pembayaran) — /me/orders hanya untuk login.
    // Bentuk respons publik: { data: { order: Order } } — beda dengan
    // /me/orders yang datar, jadi harus di-unwrap dulu.
    try {
      const { data } = await apiFetch<{ order: Order }>(`/orders/${orderNumber.value}`);
      order.value = data.order;
    } catch { order.value = null; }
  } finally { loading.value = false; }
}

const statusColor: Record<string, string> = {
  menunggu_pembayaran: 'bg-warning/15 text-warning',
  dibayar: 'bg-brand-teal/15 text-brand-teal',
  diproses: 'bg-brand-teal/15 text-brand-teal',
  dikirim: 'bg-pastel-lilac text-ink',
  selesai: 'bg-success/15 text-success',
};

const flowIndex = computed(() => {
  if (!order.value) return -1;
  return ORDER_STATUS_FLOW.indexOf(order.value.status);
});

const waHref = computed(() => {
  const text = `Halo Cap Bunga Matahari, saya ingin menanyakan pesanan ${orderNumber.value}`;
  return `https://wa.me/${config.public.waNumber}?text=${encodeURIComponent(text)}`;
});

async function buyAgain() {
  if (!order.value) return;
  // Tambahkan ulang item pertama berdasarkan nama produk; varian dicari via pencarian
  useToastStore().info('Menambahkan ke keranjang…');
  for (const it of order.value.items) {
    try {
      const { data: found } = await apiFetch<{ id: number; slug: string }[]>('/search', { query: { q: it.product_name } });
      const match = found[0];
      if (!match) continue;
      const { data: detail } = await apiFetch<{ variants: { id: number; color: string; size: string; available: boolean }[] }>(`/products/${match.slug}`);
      const v = detail.variants.find((x) => x.color === it.color && x.size === it.size) ?? detail.variants.find((x) => x.available);
      if (v) await useCartStore().add(v.id, 1);
    } catch { /* lanjut item berikutnya */ }
  }
}
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Detail Pesanan" />

    <div v-if="loading" class="space-y-3 p-3"><div class="shimmer h-24 rounded-md" /><div class="shimmer h-40 rounded-md" /></div>

    <template v-else-if="order">
      <div class="p-3">
        <!-- Status -->
        <div class="rounded-md bg-surface p-4 shadow-card">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-[12px] text-muted">Nomor pesanan</p>
              <p class="heading-font text-[15px] font-700 text-ink">{{ order.order_number }}</p>
            </div>
            <span class="rounded-full px-2.5 py-1 text-[12px] font-600" :class="statusColor[order.status] ?? 'bg-line text-muted'">{{ ORDER_STATUS_LABELS[order.status] }}</span>
          </div>

          <!-- Pembayaran manual: ajakan bayar / unggah bukti -->
          <NuxtLink
            v-if="order.status === 'menunggu_pembayaran'"
            :to="`/pembayaran/${order.order_number}`"
            class="tap mt-3 flex items-center justify-between gap-3 rounded-xl p-3"
            :class="order.payment?.status === 'awaiting_verification'
              ? 'bg-pastel-mint'
              : order.payment?.status === 'rejected' ? 'bg-danger/10' : 'bg-brand-yellow'"
          >
            <span class="min-w-0">
              <span class="block text-[13px] font-700 text-ink">
                {{ order.payment?.status === 'awaiting_verification'
                  ? 'Bukti diterima — menunggu verifikasi'
                  : order.payment?.status === 'rejected' ? 'Bukti ditolak — unggah ulang' : 'Bayar & unggah bukti pembayaran' }}
              </span>
              <span v-if="order.payment?.amount" class="block text-[12px] text-ink/70">
                {{ formatRupiah(order.payment.amount) }}<template v-if="order.payment.payment_code"> · {{ order.payment.payment_code }}</template>
              </span>
            </span>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
          </NuxtLink>

          <!-- Timeline -->
          <div class="mt-4 space-y-0">
            <div v-for="(st, i) in ORDER_STATUS_FLOW" :key="st" class="flex gap-3">
              <div class="flex flex-col items-center">
                <span class="mt-0.5 flex h-5 w-5 items-center justify-center rounded-full" :class="i <= flowIndex ? 'bg-brand-teal' : 'bg-line'">
                  <svg v-if="i <= flowIndex" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5" /></svg>
                </span>
                <span v-if="i < ORDER_STATUS_FLOW.length - 1" class="w-0.5 flex-1" :class="i < flowIndex ? 'bg-brand-teal' : 'bg-line'" />
              </div>
              <div class="pb-4">
                <p class="text-[13px]" :class="i <= flowIndex ? 'font-600 text-ink' : 'text-muted'">{{ ORDER_STATUS_LABELS[st] }}</p>
                <p v-if="order.timeline.find((t) => t.to_status === st)" class="text-[11px] text-muted">{{ formatDateTime(order.timeline.find((t) => t.to_status === st)!.created_at) }}</p>
              </div>
            </div>
          </div>

          <!-- Pengiriman -->
          <div v-if="order.shipment" class="mt-1 rounded-md border border-line p-3">
            <div class="flex items-center justify-between">
              <div>
                <p class="text-[11px] text-muted">{{ order.shipment.courier.toUpperCase() }} · Resi</p>
                <p v-if="order.shipment.tracking_number" class="heading-font text-[15px] font-700 text-ink tabular-nums">{{ order.shipment.tracking_number }}</p>
                <p v-else class="text-[13px] text-muted">Resi terbit saat kurir menjemput paket</p>
              </div>
              <CopyButton v-if="order.shipment.tracking_number" :value="order.shipment.tracking_number" />
            </div>
            <ol v-if="order.shipment.events?.length" class="mt-3 space-y-2 border-l-2 border-line pl-3">
              <li v-for="(e, i) in [...order.shipment.events].reverse()" :key="e.occurred_at + e.status">
                <p class="text-[13px]" :class="i === 0 ? 'font-600 text-ink' : 'text-muted'">{{ e.label }}</p>
                <p class="text-[11px] text-muted">{{ formatDateTime(e.occurred_at) }}</p>
              </li>
            </ol>
            <a
              v-if="order.shipment.tracking_url"
              :href="order.shipment.tracking_url"
              target="_blank"
              rel="noopener"
              class="tap mt-3 flex items-center justify-center gap-2 rounded-full bg-brand-teal py-2.5 text-[13px] font-700 text-white"
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
              Lacak Pengiriman
            </a>
          </div>
        </div>

        <!-- Item -->
        <div class="mt-3 rounded-md bg-surface p-3 shadow-card">
          <h2 class="heading-font mb-2 text-[14px] font-700 text-ink">Item</h2>
          <ul class="divide-y divide-line">
            <li v-for="(it, i) in order.items" :key="i" class="flex gap-3 py-2">
              <img :src="it.image ?? ''" :alt="it.product_name" class="h-16 aspect-[3/4] rounded-md object-cover" loading="lazy" decoding="async" />
              <div class="min-w-0 flex-1">
                <p class="line-clamp-2 text-[13px] font-600 text-ink">{{ it.product_name }}</p>
                <p class="text-[12px] text-muted">{{ it.color }} · {{ it.size }} · x{{ it.quantity }}</p>
                <p class="heading-font text-[13px] font-700 text-brand-teal">{{ formatRupiah(it.subtotal) }}</p>
              </div>
            </li>
          </ul>
        </div>

        <!-- Ringkasan -->
        <div class="mt-3 rounded-md bg-surface p-4 shadow-card">
          <dl class="space-y-1.5 text-[13px]">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd>{{ formatRupiah(order.subtotal) }}</dd></div>
            <div class="flex justify-between"><dt class="text-muted">Ongkir</dt><dd>{{ formatRupiah(order.shipping_cost) }}</dd></div>
            <div v-if="order.discount > 0" class="flex justify-between"><dt class="text-muted">Diskon</dt><dd class="text-success">−{{ formatRupiah(order.discount) }}</dd></div>
            <div class="flex justify-between border-t border-line pt-1.5"><dt class="font-700 text-ink">Total</dt><dd class="heading-font text-[16px] font-700 text-brand-teal">{{ formatRupiah(order.total) }}</dd></div>
          </dl>
        </div>

        <!-- Alamat -->
        <div class="mt-3 rounded-md bg-surface p-4 shadow-card">
          <h2 class="heading-font mb-1 text-[14px] font-700 text-ink">Alamat Pengiriman</h2>
          <p class="text-[13px] text-muted">{{ order.address.recipient }} · {{ order.address.phone }}<br />{{ order.address.detail }}, {{ order.address.district }}, {{ order.address.city }}, {{ order.address.province }} {{ order.address.postal_code }}</p>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-2">
          <button class="tap rounded-full border border-line py-3 text-[13px] font-700 text-ink" @click="buyAgain">Beli Lagi</button>
          <a :href="waHref" target="_blank" rel="noopener" class="tap flex items-center justify-center gap-1.5 rounded-full bg-[#25D366] py-3 text-[13px] font-700 text-white" @click="track('click_whatsapp', { location: 'order_detail' })">
            Hubungi via WhatsApp
          </a>
        </div>
      </div>
    </template>

    <EmptyState v-else icon="box" title="Pesanan tidak ditemukan" action-label="Ke beranda" action-to="/" />
  </div>
</template>
