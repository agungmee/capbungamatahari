<script setup lang="ts">
import { useCartStore } from '~/stores/cart';

const cart = useCartStore();
const route = useRoute();
const brand = useBrand();

// Identitas brand (logo/favicon) diisi sekali saat render pertama.
const { data: brandData } = await useAsyncData('brand', async () => {
  try {
    const { data } = await apiFetch<BrandInfo>('/brand');
    return data;
  } catch {
    return null;
  }
});
if (brandData.value) brand.value = { ...brand.value, ...brandData.value };

// Favicon dari pengaturan admin; fallback ke aset statis toko.
const iconHref = computed(() => brand.value.favicon_url || '/favicon.ico');
useHead({
  link: [
    { key: 'icon', rel: 'icon', type: brandIconType(brand.value.favicon_url), href: iconHref.value },
    {
      key: 'apple-touch-icon',
      rel: 'apple-touch-icon',
      href: brand.value.favicon_url || '/apple-touch-icon.png',
      type: brandIconType(brand.value.favicon_url),
    },
  ],
});

// Halaman katalog memakai container lebar (max-w-7xl); halaman transaksional
// dan dokumen tetap ramping agar nyaman. Mobile selalu max-w-[520px].
const WIDE_PREFIXES = ['/kategori', '/cari', '/wishlist', '/pesanan'];
const isWide = computed(
  () => route.path === '/' || WIDE_PREFIXES.some((p) => route.path.startsWith(p)),
);

onMounted(() => {
  cart.ensureCartToken();
  cart.fetch();
});
</script>

<template>
  <div class="relative min-h-dvh bg-bg">
    <!-- Header desktop di layout agar full-bleed & sticky di luar container konten -->
    <DesktopHeader />
    <div
      class="relative mx-auto w-full"
      :class="isWide
        ? 'max-w-[520px] lg:max-w-7xl lg:px-8'
        : 'max-w-[520px] lg:max-w-2xl'"
    >
      <slot />
    </div>
    <DesktopFooter />
    <AppBottomNav />
  </div>
</template>
