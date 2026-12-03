<script setup lang="ts">
import type { ProductCard as Product, WishlistItem } from '@cbm/shared';
import { useWishlistStore } from '~/stores/wishlist';
import { useAuthStore } from '~/stores/auth';

useHead({ title: 'Wishlist — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const wish = useWishlistStore();
const auth = useAuthStore();
const products = ref<Product[]>([]);
const loading = ref(true);

onMounted(async () => {
  auth.init();
  wish.init();
  if (auth.isAuthenticated) {
    try {
      const { data } = await apiFetch<WishlistItem[]>('/me/wishlist');
      products.value = data.map((w) => w.product);
    } catch { products.value = []; }
  }
  loading.value = false;
});
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Wishlist" />

    <div v-if="loading" class="p-3"><SkeletonProduct :count="4" /></div>

    <EmptyState
      v-else-if="!products.length"
      icon="heart"
      title="Wishlist kosong"
      description="Simpan produk favorit dengan menekan ikon hati."
      action-label="Belanja sekarang"
      action-to="/"
    />

    <ProductGrid v-else :products="products" :cols="4" class="mt-3" />
  </div>
</template>
