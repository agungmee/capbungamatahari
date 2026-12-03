<script setup lang="ts">
import { formatRupiah } from '@cbm/shared';
import { useCartStore } from '~/stores/cart';

useHead({
  title: 'Keranjang — Cap Bunga Matahari',
  meta: [{ name: 'description', content: 'Keranjang belanja Anda di Cap Bunga Matahari.' }],
});

const cart = useCartStore();
const voucherSheet = ref(false);
const voucherCode = ref('');
// Voucher disimpan di cart store agar berpindah ke checkout.
const appliedVoucher = computed(() => cart.voucher);
const voucherError = ref('');
const checking = ref(false);

onMounted(() => cart.fetch());

const items = computed(() => cart.cart?.items ?? []);
// Ringkasan & voucher memakai item terpilih saja (yang ikut dibayar);
// sisanya tetap tersimpan di keranjang.
const subtotal = computed(() => cart.selectedSubtotal);
const pilihSemua = computed(() => cart.allSelected);
const jumlahDipilih = computed(() => cart.selectedCount);
const discount = computed(() => appliedVoucher.value?.discount ?? cart.cart?.discount ?? 0);
const total = computed(() => Math.max(0, subtotal.value - discount.value));

async function changeQty(item: { id: number; quantity: number; stock: number }, delta: number) {
  const next = item.quantity + delta;
  if (next < 1 || next > item.stock) {
    if (next > item.stock) useToastStore().error('Jumlah melebihi stok tersedia');
    return;
  }
  await cart.updateQty(item.id, next);
}

async function applyVoucher() {
  if (!voucherCode.value.trim()) return;
  checking.value = true;
  voucherError.value = '';
  try {
    const { data } = await cart.validateVoucher(voucherCode.value.trim(), subtotal.value);
    voucherSheet.value = false;
    useToastStore().success('Voucher diterapkan');
    return data;
  } catch (err) {
    voucherError.value = err instanceof Error ? err.message : 'Voucher tidak valid';
  } finally {
    checking.value = false;
  }
}
function removeVoucher() {
  cart.clearVoucher();
  voucherCode.value = '';
}

function goToCheckout() {
  if (jumlahDipilih.value === 0) {
    useToastStore().error('Pilih dulu produk yang mau dibayar');
    return;
  }
  track('begin_checkout', { value: total.value, items: jumlahDipilih.value });
  navigateTo('/checkout');
}
</script>

<template>
  <div class="pb-40">
    <AppHeader back title="Keranjang" />

    <div v-if="cart.loading && !cart.cart" class="p-3 space-y-3">
      <div v-for="i in 3" :key="i" class="shimmer h-24 rounded-md" />
    </div>

    <EmptyState
      v-else-if="!items.length"
      icon="cart"
      title="Keranjang kosong"
      description="Yuk mulai belanja dan isi dapur dengan bumbu pilihan."
      action-label="Mulai belanja"
      action-to="/"
    />

    <template v-else>
      <!-- Pilih semua: baris ini yang menentukan item ikut dibayar -->
      <label
        v-if="items.length"
        class="mx-3 mt-3 flex items-center gap-2.5 rounded-md bg-surface px-3 py-2.5 shadow-card"
      >
        <input
          type="checkbox"
          class="h-5 w-5 accent-[#3F6B4E]"
          :checked="pilihSemua"
          @change="cart.setAllSelected(($event.target as HTMLInputElement).checked)"
        />
        <span class="text-[13px] font-600 text-ink">Pilih semua</span>
        <span class="ml-auto text-[12px] text-muted">{{ jumlahDipilih }}/{{ items.length }} dipilih</span>
      </label>

      <ul class="space-y-3 p-3">
        <li v-for="item in items" :key="item.id" class="flex gap-3 rounded-md bg-surface p-3 shadow-card">
          <input
            type="checkbox"
            class="mt-2 h-5 w-5 shrink-0 accent-[#3F6B4E]"
            :checked="cart.isItemSelected(item.id)"
            :aria-label="`Pilih ${item.product.name}`"
            @change="cart.toggleSelect(item.id)"
          />
          <NuxtLink :to="`/produk/${item.product.slug}`" class="shrink-0">
            <img :src="item.product.image" :alt="item.product.name" class="h-20 aspect-[3/4] rounded-md object-cover" width="60" height="80" loading="lazy" decoding="async" />
          </NuxtLink>
          <div class="min-w-0 flex-1">
            <div class="flex items-start justify-between gap-2">
              <p class="line-clamp-2 text-[13px] font-600 text-ink">{{ item.product.name }}</p>
              <button class="tap shrink-0" :aria-label="'Hapus'" @click="cart.remove(item.id)">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#736E64" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6L6 18M6 6l12 12" /></svg>
              </button>
            </div>
            <p class="mt-0.5 text-[12px] text-muted">{{ item.variant.color }} · {{ item.variant.size }}</p>
            <p class="heading-font mt-1 text-[14px] font-700 text-brand-teal">{{ formatRupiah(item.unit_price) }}</p>
            <div class="mt-2 flex items-center justify-between">
              <div class="flex items-center gap-3 rounded-full border border-line px-2 py-1">
                <button class="tap flex h-6 w-6 items-center justify-center rounded-full text-ink" :disabled="item.quantity <= 1" @click="changeQty(item, -1)">−</button>
                <span class="min-w-4 text-center text-[14px] font-600">{{ item.quantity }}</span>
                <button class="tap flex h-6 w-6 items-center justify-center rounded-full bg-brand-yellow text-ink" :disabled="item.quantity >= item.stock" @click="changeQty(item, 1)">+</button>
              </div>
              <p v-if="item.quantity >= item.stock" class="text-[11px] font-600 text-danger">Stok tersisa {{ item.stock }}</p>
            </div>
          </div>
        </li>
      </ul>

      <!-- Voucher -->
      <div class="px-3">
        <button class="tap flex w-full items-center justify-between rounded-md bg-surface p-3 shadow-card" @click="voucherSheet = true">
          <span class="flex items-center gap-2 text-[13px] font-600 text-ink">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3F6B4E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v8H4v-8M2 7h20v5H2zM12 22V7M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z" /></svg>
            Gunakan Voucher Promo
          </span>
          <span v-if="appliedVoucher" class="text-[12px] font-600 text-brand-teal">−{{ formatRupiah(appliedVoucher.discount) }}</span>
          <svg v-else width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#736E64" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6" /></svg>
        </button>
      </div>

      <!-- Ringkasan -->
      <div class="mx-3 mt-3 rounded-md bg-surface p-4 shadow-card">
        <h2 class="heading-font mb-3 text-[15px] font-700 text-ink">Ringkasan Belanja</h2>
        <dl class="space-y-2 text-[13px]">
          <div class="flex justify-between">
            <dt class="text-muted">Subtotal ({{ jumlahDipilih }} item dipilih)</dt>
            <dd class="font-600 text-ink">{{ formatRupiah(subtotal) }}</dd>
          </div>
          <div class="flex justify-between"><dt class="text-muted">Ongkir</dt><dd class="text-muted">Dihitung saat checkout</dd></div>
          <div v-if="discount > 0" class="flex justify-between"><dt class="text-muted">Diskon voucher</dt><dd class="font-600 text-success">−{{ formatRupiah(discount) }}</dd></div>
          <div class="flex justify-between border-t border-line pt-2"><dt class="font-700 text-ink">Total</dt><dd class="heading-font text-[17px] font-700 text-brand-teal">{{ formatRupiah(total) }}</dd></div>
        </dl>
      </div>

      <!-- Tombol bayar: di atas bottom nav agar tidak menumpuk -->
      <div class="fixed inset-x-0 bottom-[var(--bottom-bar-h)] z-30 mx-auto w-full max-w-[520px] border-t border-line bg-surface px-3 py-2.5 lg:bottom-0">
        <button
          class="tap w-full rounded-full py-3 text-[15px] font-700 text-white"
          :class="jumlahDipilih > 0 ? 'bg-brand-teal active:bg-brand-teal-dark' : 'bg-line text-muted'"
          :disabled="jumlahDipilih === 0"
          @click="goToCheckout"
        >
          {{ jumlahDipilih > 0 ? `Bayar Sekarang (${jumlahDipilih} item)` : 'Pilih produk untuk dibayar' }}
        </button>
      </div>

      <!-- Voucher sheet -->
      <BottomSheet v-model="voucherSheet" title="Voucher Promo">
        <div class="space-y-2">
          <div v-if="appliedVoucher" class="flex items-center justify-between rounded-md bg-pastel-mint/40 p-3">
            <span class="text-[13px] font-600">{{ appliedVoucher.code }}</span>
            <button class="text-[12px] font-600 text-danger" @click="removeVoucher">Hapus</button>
          </div>
          <input v-model="voucherCode" type="text" placeholder="Masukkan kode voucher" class="w-full rounded-md border border-line px-3 py-2.5 text-[16px] uppercase" />
          <p v-if="voucherError" class="text-[12px] text-danger">{{ voucherError }}</p>
          <button class="tap w-full rounded-full bg-brand-teal py-3 text-[14px] font-700 text-white" :disabled="checking" @click="applyVoucher">{{ checking ? 'Memeriksa...' : 'Terapkan' }}</button>
        </div>
      </BottomSheet>
    </template>
  </div>
</template>
