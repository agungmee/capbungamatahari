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
  <article
    class="group reveal hover-lift relative flex flex-col overflow-hidden rounded-md bg-surface shadow-card lg:rounded-2xl lg:border lg:border-black/5 lg:shadow-sm lg:hover:shadow-md"
    :style="animStyle"
  >
    <div class="relative block">
      <NuxtLink
        :to="`/produk/${product.slug}`"
        class="relative block"
        style="aspect-ratio: 1 / 1"
        @click="track('select_item', { item_id: product.id, item_name: product.name })"
      >
        <img
          :src="product.image"
          :alt="product.name"
          class="h-full w-full object-cover"
          width="400"
          height="400"
          loading="lazy"
          decoding="async"
        />
        <span
          v-if="discounted"
          class="absolute left-2 top-2 rounded-full bg-danger px-2 py-0.5 text-[11px] font-700 text-white lg:bg-danger-dark"
        >-{{ product.discount_percent }}%</span>
      </NuxtLink>

      <!-- Overlay tambah cepat (desktop only, hover/focus) -->
      <button
        class="absolute inset-x-2 bottom-2 hidden h-10 items-center justify-center rounded-full bg-brand-teal text-[13px] font-700 text-white opacity-0 shadow-card transition-opacity duration-200 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:ring-offset-2 focus-visible:outline-none group-hover:opacity-100 lg:flex"
        :disabled="product.stock <= 0"
        :aria-label="`Tambah ${product.name} ke keranjang`"
        @click="onAdd"
      >
        <svg class="mr-1.5" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
        Tambah ke Keranjang
      </button>
    </div>

    <button
      class="tap absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-full bg-white/90 shadow-card focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
      :aria-label="wished ? 'Hapus dari wishlist' : 'Tambah ke wishlist'"
      :aria-pressed="wished"
      @click="toggleWish"
    >
      <svg width="17" height="17" viewBox="0 0 24 24" :class="{ pop: wishPopped }" :fill="wished ? '#E2574C' : 'none'" stroke="#E2574C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
    </button>

    <div class="flex flex-1 flex-col gap-1 p-2.5 lg:p-3">
      <NuxtLink :to="`/produk/${product.slug}`" class="line-clamp-2 min-h-[34px] text-[13px] font-600 leading-tight text-ink lg:text-[14px]">{{ product.name }}</NuxtLink>
      <div class="flex items-baseline gap-1.5">
        <span class="heading-font text-[15px] font-700 text-brand-teal lg:text-[16px]">{{ formatRupiah(displayPrice) }}</span>
        <span v-if="discounted" class="text-[11px] text-muted line-through lg:text-muted-strong">{{ formatRupiah(product.price) }}</span>
      </div>
      <StarRating :rating="product.rating" :count="product.review_count" :size="12" class="lg:[&_span]:text-muted-strong" />
      <div v-if="product.sizes.length" class="flex flex-wrap gap-1">
        <span v-for="s in product.sizes.slice(0, 4)" :key="s" class="rounded border border-line px-1.5 py-0.5 text-[10px] text-muted lg:text-muted-strong">{{ s }}</span>
      </div>
      <button
        class="tap mt-auto flex items-center justify-center gap-1 rounded-full px-3 py-2 text-[13px] font-700 text-white focus-visible:ring-2 focus-visible:ring-brand-teal-dark focus-visible:ring-offset-2 focus-visible:outline-none lg:hidden"
        :class="product.stock > 0 ? 'bg-brand-teal active:bg-brand-teal-dark' : 'bg-muted'"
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
