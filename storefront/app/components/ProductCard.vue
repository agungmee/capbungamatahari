<script setup lang="ts">
import type { ProductCard as Product } from '@cbm/shared';
import { formatRupiah } from '@cbm/shared';
import { useWishlistStore } from '~/stores/wishlist';
import { useCartStore } from '~/stores/cart';

const props = defineProps<{ product: Product; index?: number }>();
const wish = useWishlistStore();
const cart = useCartStore();

const wishPopped = ref(false);
const sheetOpen = ref(false);

const wished = computed(() => wish.has(props.product.id));
const discounted = computed(() => props.product.sale_price != null && props.product.discount_percent > 0);
const displayPrice = computed(() => (discounted.value ? props.product.sale_price! : props.product.price));

const animStyle = computed(() =>
  props.index !== undefined && props.index < 12 ? { animationDelay: `${props.index * 40}ms` } : undefined,
);

function toggleWish() {
  wish.toggle(props.product);
  wishPopped.value = true;
  setTimeout(() => { wishPopped.value = false; }, 320);
}

function onAdd() {
  // Banyak ukuran -> buka sheet; satu varian tersedia -> langsung tambah.
  const available = props.product.colors.length > 1 || props.product.sizes.length > 1;
  if (props.product.stock <= 0) return;
  if (available) {
    sheetOpen.value = true;
  } else {
    // fallback: buka sheet juga agar memilih varian valid
    sheetOpen.value = true;
  }
}
</script>

<template>
  <!-- Kartu seragam: tinggi mengikuti sel grid (h-full) dan setiap baris
       info punya tinggi tetap, jadi semua kartu dalam satu baris sama besar
       walau nama, ukuran, atau rating berbeda. -->
  <article
    class="group reveal hover-lift relative flex h-full flex-col rounded-2xl border border-line/80 bg-surface p-2 shadow-card lg:p-2.5"
    :style="animStyle"
  >
    <div class="relative">
      <NuxtLink
        :to="`/produk/${product.slug}`"
        class="relative block overflow-hidden rounded-xl bg-[#F6F3EC]"
        style="aspect-ratio: 1 / 1"
        @click="track('select_item', { item_id: product.id, item_name: product.name })"
      >
        <img
          :src="product.image"
          :alt="product.name"
          class="h-full w-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.03]"
          width="400"
          height="400"
          loading="lazy"
          decoding="async"
        />
        <span
          v-if="discounted"
          class="absolute left-2 top-2 rounded-full bg-danger-dark px-2 py-0.5 text-[11px] font-700 text-white"
        >-{{ product.discount_percent }}%</span>
        <span
          v-if="product.stock <= 0"
          class="absolute inset-x-2 bottom-2 rounded-full bg-white/90 py-1 text-center text-[11px] font-700 text-muted-strong backdrop-blur-sm"
        >Stok habis</span>
      </NuxtLink>

      <!-- Tambah cepat (desktop, saat hover/focus) -->
      <button
        v-if="product.stock > 0"
        class="absolute inset-x-2 bottom-2 hidden h-10 translate-y-1 items-center justify-center rounded-full bg-brand-teal/95 text-[13px] font-700 text-white opacity-0 shadow-card backdrop-blur-sm transition duration-200 focus-visible:translate-y-0 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:ring-offset-2 focus-visible:outline-none group-hover:translate-y-0 group-hover:opacity-100 lg:flex"
        :aria-label="`Tambah ${product.name} ke keranjang`"
        @click="onAdd"
      >
        <svg class="mr-1.5" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
        Tambah ke Keranjang
      </button>

      <button
        class="tap absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-full bg-white/90 shadow-sm backdrop-blur-sm focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
        :aria-label="wished ? 'Hapus dari wishlist' : 'Tambah ke wishlist'"
        :aria-pressed="wished"
        @click="toggleWish"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" :class="{ pop: wishPopped }" :fill="wished ? '#E2574C' : 'none'" :stroke="wished ? '#E2574C' : '#5A554B'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
      </button>
    </div>

    <div class="flex flex-1 flex-col px-1 pt-2.5 pb-1 lg:px-1.5">
      <!-- Baris meta tinggi tetap: ukuran kemasan + rating (bila ada ulasan) -->
      <div class="flex h-5 items-center gap-2 overflow-hidden">
        <span v-if="product.sizes.length" class="truncate rounded-md bg-bg px-1.5 py-0.5 text-[10.5px] font-600 tracking-wide text-muted-strong uppercase">{{ product.sizes[0] }}</span>
        <span v-if="product.review_count > 0" class="flex shrink-0 items-center gap-0.5 text-[11px] text-muted-strong">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="#E8A13A" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" /></svg>
          {{ product.rating.toFixed(1) }} <span class="text-muted">({{ product.review_count }})</span>
        </span>
      </div>

      <NuxtLink :to="`/produk/${product.slug}`" class="mt-1.5 line-clamp-2 min-h-[2.6em] text-[13px] leading-[1.3] font-500 text-ink hover:text-brand-teal lg:text-[14px]">{{ product.name }}</NuxtLink>

      <div class="mt-auto flex min-h-[44px] flex-col justify-end pt-2">
        <span v-if="discounted" class="text-[11px] leading-none text-muted line-through">{{ formatRupiah(product.price) }}</span>
        <span class="heading-font mt-1 text-[15px] leading-none font-600 text-ink lg:text-[16px]">{{ formatRupiah(displayPrice) }}</span>
      </div>

      <button
        class="tap mt-2.5 flex h-9 items-center justify-center gap-1 rounded-xl text-[13px] font-700 focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:ring-offset-2 focus-visible:outline-none lg:hidden"
        :class="product.stock > 0 ? 'bg-pastel-mint text-brand-teal-dark active:bg-brand-teal active:text-white' : 'bg-bg text-muted'"
        :disabled="product.stock <= 0"
        @click="onAdd"
      >
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
        {{ product.stock > 0 ? 'Keranjang' : 'Stok habis' }}
      </button>
    </div>

    <AddToCartSheet :product="product" v-model="sheetOpen" />
  </article>
</template>
