<script setup lang="ts">
import type { ProductDetail, ProductCard as Product } from '@cbm/shared';
import { formatRupiah } from '@cbm/shared';
import { useCartStore } from '~/stores/cart';
import { useWishlistStore } from '~/stores/wishlist';

const route = useRoute();
const slug = computed(() => String(route.params.slug));
const config = useRuntimeConfig();
const cart = useCartStore();
const wish = useWishlistStore();

const activeImage = ref(0);
const selectedColor = ref('');
const selectedSize = ref('');
const descExpanded = ref(false);
const shaking = ref(false);
const wishPopped = ref(false);

// Ambil di setup agar ter-SSR (SEO katalog — PRD §9.9, ADR-0001).
const { data: loaded, status } = await useAsyncData(
  `product-${route.params.slug}`,
  async () => {
    try {
      const [{ data }, { data: rel }] = await Promise.all([
        apiFetch<ProductDetail>(`/products/${route.params.slug}`),
        apiFetch<Product[]>(`/products/${route.params.slug}/related`).catch(() => ({ data: [] as Product[] })),
      ]);
      return { detail: data as ProductDetail | null, related: rel.slice(0, 8) };
    } catch {
      // Produk tidak ditemukan -> tampilkan EmptyState, bukan halaman error Nuxt.
      return { detail: null, related: [] as Product[] };
    }
  },
  { watch: [() => route.params.slug] },
);

const product = computed(() => loaded.value?.detail ?? null);
const related = computed(() => loaded.value?.related ?? []);
const loading = computed(() => status.value === 'pending');

// Bentuk pertama jadi pilihan awal (juga saat hydration).
watch(product, (p) => {
  if (p && !selectedColor.value) selectedColor.value = p.colors[0]?.name ?? '';
}, { immediate: true });

// Ganti warna -> galeri di depan berganti ke foto varian itu, jadi indeks
// slide aktif harus kembali ke awal (kalau tidak menunjuk foto salah).
watch(selectedColor, () => {
  activeImage.value = 0;
  galleryScroll.value?.scrollTo({ left: 0 });
});

/** Thumbnail -> geser carousel gambar utama ke slide itu. */
const galleryScroll = ref<HTMLElement | null>(null);

function pickImage(i: number): void {
  activeImage.value = i;
  galleryScroll.value?.scrollTo({ left: i * galleryScroll.value.clientWidth, behavior: 'smooth' });
}

/** Sinkronkan ring thumbnail saat gambar utama digeser (swipe) manual. */
function onGalleryScroll(): void {
  const el = galleryScroll.value;
  if (!el) return;
  const i = Math.round(el.scrollLeft / Math.max(1, el.clientWidth));
  if (i !== activeImage.value && i < images.value.length) activeImage.value = i;
}

onMounted(() => {
  const p = product.value;
  if (p) track('view_item', { item_id: p.id, item_name: p.name, price: p.sale_price ?? p.price });
});

useHead({
  title: computed(() => (product.value ? `${product.value.name} — Cap Bunga Matahari` : 'Produk — Cap Bunga Matahari')),
  meta: computed(() => {
    if (!product.value) return [];
    const price = product.value.sale_price ?? product.value.price;
    return [
      { name: 'description', content: product.value.description?.slice(0, 155) || product.value.name },
      { property: 'og:title', content: product.value.name },
      { property: 'og:description', content: product.value.description?.slice(0, 155) || product.value.name },
      { property: 'og:type', content: 'product' },
      { property: 'og:image', content: product.value.image },
      { property: 'product:price:amount', content: String(price) },
      { property: 'product:price:currency', content: 'IDR' },
    ];
  }),
  script: computed(() => {
    if (!product.value) return [];
    const p = product.value;
    const price = p.sale_price ?? p.price;
    return [{
      type: 'application/ld+json',
      innerHTML: JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'Product',
        name: p.name,
        image: p.images.length ? p.images : [p.image],
        description: p.description,
        sku: p.variants[0]?.sku,
        brand: { '@type': 'Brand', name: 'Cap Bunga Matahari' },
        aggregateRating: p.review_count > 0 ? { '@type': 'AggregateRating', ratingValue: p.rating, reviewCount: p.review_count } : undefined,
        offers: {
          '@type': 'Offer',
          price,
          priceCurrency: 'IDR',
          availability: p.stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
          url: `${config.public.siteUrl}/produk/${p.slug}`,
        },
      }),
    }];
  }),
});

const variants = computed(() => product.value?.variants ?? []);
const sizesForColor = computed(() => variants.value.filter((v) => v.color === selectedColor.value));
const chosen = computed(() => variants.value.find((v) => v.color === selectedColor.value && v.size === selectedSize.value));
const displayPrice = computed(() => (product.value ? (product.value.sale_price ?? product.value.price) : 0));

/* Hitung mundur flash sale (client-only — SSR placeholder dulu). */
const flashRemaining = ref<string | null>(null);
let flashTimer: ReturnType<typeof setInterval> | undefined;

function tickFlash(): void {
  const ends = product.value?.flash_sale?.ends_at;
  if (!ends) {
    flashRemaining.value = null;
    return;
  }
  const diff = Math.max(0, new Date(ends).getTime() - Date.now());
  const pad = (n: number): string => String(n).padStart(2, '0');
  flashRemaining.value = `${pad(Math.floor(diff / 3_600_000))}:${pad(Math.floor((diff % 3_600_000) / 60_000))}:${pad(Math.floor((diff % 60_000) / 1000))}`;
}

watch(product, () => {
  tickFlash();
  if (product.value?.flash_sale && flashTimer === undefined) {
    flashTimer = setInterval(tickFlash, 1000);
  }
}, { immediate: true });

onUnmounted(() => {
  if (flashTimer !== undefined) clearInterval(flashTimer);
});

function sizeAvailable(size: string): boolean {
  const v = variants.value.find((x) => x.color === selectedColor.value && x.size === size);
  return !!v && v.available && v.stock > 0;
}

function shake() {
  shaking.value = true;
  setTimeout(() => { shaking.value = false; }, 320);
}

async function addToCart() {
  if (!product.value) return;
  if (!selectedSize.value) {
    shake();
    useToastStore().error('Pilih kemasan dulu');
    return;
  }
  const vid = chosen.value?.id;
  if (vid) await cart.add(vid, 1);
}
function buyNow() {
  if (!product.value) return;
  if (!selectedSize.value) { shake(); useToastStore().error('Pilih kemasan dulu'); return; }
  const vid = chosen.value?.id;
  if (vid) {
    cart.add(vid, 1).then(() => navigateTo('/checkout'));
  }
}
function toggleWish() {
  if (!product.value) return;
  wish.toggle(product.value);
  wishPopped.value = true;
  setTimeout(() => { wishPopped.value = false; }, 320);
}

const waHref = computed(() => {
  if (!product.value) return '#';
  const text = `Halo Cap Bunga Matahari, saya tanya produk: ${product.value.name} (SKU ${product.value.variants[0]?.sku ?? '-'})`;
  return `https://wa.me/${config.public.waNumber}?text=${encodeURIComponent(text)}`;
});

/* Bar atas mengambang (mobile): transparan di atas foto, berubah jadi bar
   putih berjudul setelah foto lewat — tombol kembali selalu terjangkau. */
const router = useRouter();
const scrolledPastImage = ref(false);

function goBack(): void {
  if (window.history.length > 1) router.back();
  else router.push('/');
}

function onWindowScroll(): void {
  const h = galleryScroll.value?.clientHeight ?? window.innerWidth;
  scrolledPastImage.value = window.scrollY > h - 72;
}

onMounted(() => {
  window.addEventListener('scroll', onWindowScroll, { passive: true });
  onWindowScroll();
});
onUnmounted(() => window.removeEventListener('scroll', onWindowScroll));

const images = computed(() => {
  const p = product.value;
  if (!p) return [];

  const gallery = p.images.length ? p.images : [p.image];

  // Foto khusus warna terpilih didahulukan agar pelanggan melihat produk
  // persis sesuai pilihannya; galeri tetap di belakang agar semua gambar
  // tetap bisa dilihat.
  const variantImage = variants.value.find(
    (v) => v.color === selectedColor.value && v.image,
  )?.image;

  return variantImage ? [variantImage, ...gallery.filter((img) => img !== variantImage)] : gallery;
});
</script>

<template>
  <div class="pb-40">
    <!-- Bar atas mobile: tombol kembali & wishlist mengambang di atas foto -->
    <div
      class="fixed inset-x-0 top-0 z-40 mx-auto flex w-full max-w-[520px] items-center gap-2 px-3 pb-2 transition-colors duration-200 lg:hidden"
      :class="scrolledPastImage ? 'bg-surface/95 shadow-card backdrop-blur' : 'bg-transparent'"
      style="padding-top: calc(env(safe-area-inset-top, 0px) + 0.5rem)"
    >
      <button
        class="tap flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/90 shadow-card backdrop-blur focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
        aria-label="Kembali"
        @click="goBack"
      >
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2A2925" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6" /></svg>
      </button>
      <p
        class="heading-font min-w-0 flex-1 truncate text-[16px] font-700 text-ink transition-opacity duration-200"
        :class="scrolledPastImage ? 'opacity-100' : 'opacity-0'"
        :aria-hidden="!scrolledPastImage"
      >{{ product?.name }}</p>
      <button
        v-if="product"
        class="tap flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/90 shadow-card backdrop-blur"
        aria-label="Wishlist"
        :aria-pressed="wish.has(product.id)"
        @click="toggleWish"
      >
        <svg width="20" height="20" viewBox="0 0 24 24" :class="{ pop: wishPopped }" :fill="wish.has(product.id) ? '#E2574C' : 'none'" stroke="#E2574C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
      </button>
    </div>

    <div v-if="loading" class="lg:p-3">
      <div class="shimmer aspect-square w-full lg:rounded-lg" />
      <div class="mt-4 space-y-2 px-3"><div class="shimmer h-4 w-3/4 rounded" /><div class="shimmer h-6 w-1/2 rounded" /></div>
    </div>

    <template v-else-if="product">
      <!-- Galeri -->
      <div class="relative">
        <div ref="galleryScroll" class="no-scrollbar flex snap-x snap-mandatory overflow-x-auto" @scroll.passive="onGalleryScroll">
          <img
            v-for="(img, i) in images"
            :key="i"
            :src="img"
            :alt="`${product.name} foto ${i + 1}`"
            class="aspect-square w-full shrink-0 snap-center object-cover"
            width="800"
            height="800"
            :loading="i === 0 ? 'eager' : 'lazy'"
            decoding="async"
          />
        </div>
        <button
          class="tap absolute right-3 top-3 hidden h-10 w-10 lg:flex items-center justify-center rounded-full bg-white/90 shadow-card"
          :aria-label="'Wishlist'"
          :aria-pressed="wish.has(product.id)"
          @click="toggleWish"
        >
          <svg width="20" height="20" viewBox="0 0 24 24" :class="{ pop: wishPopped }" :fill="wish.has(product.id) ? '#E2574C' : 'none'" stroke="#E2574C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
        </button>
        <span v-if="images.length > 1" class="absolute bottom-3 right-3 rounded-full bg-ink/60 px-2.5 py-0.5 text-[12px] font-600 text-white tabular-nums backdrop-blur">{{ activeImage + 1 }}/{{ images.length }}</span>
        <span v-if="product.discount_percent > 0" class="absolute bottom-3 left-3 rounded-full lg:bottom-auto lg:top-3 bg-danger px-2.5 py-1 text-[12px] font-700 text-white">-{{ product.discount_percent }}%</span>
      </div>

      <!-- Thumbnail -->
      <div v-if="images.length > 1" class="no-scrollbar mt-2 flex gap-2 overflow-x-auto px-3">
        <img
          v-for="(img, i) in images.slice(0, 6)"
          :key="i"
          :src="img"
          :alt="`Thumbnail ${i + 1}`"
          class="h-16 aspect-square shrink-0 rounded-md object-cover"
          :class="i === activeImage ? 'ring-2 ring-brand-teal' : ''"
          loading="lazy"
          decoding="async"
          @click="pickImage(i)"
        />
      </div>

      <div class="px-3 pt-3">
        <h1 class="heading-font text-[19px] font-700 leading-tight text-ink">{{ product.name }}</h1>
        <!-- Badge flash sale: harga sudah terlipat di displayPrice (sale_price). -->
        <div v-if="product.flash_sale" class="mt-1.5 flex items-center gap-2">
          <span class="inline-flex items-center gap-1 rounded-md bg-gradient-to-r from-[#FF7337] to-[#EE4D2D] px-2 py-0.5 text-[11px] font-700 text-white">
            <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" /></svg>
            FLASH SALE
          </span>
          <span v-if="flashRemaining" class="text-[12px] font-600 text-[#C1391B]">
            Berakhir dalam <span class="tabular-nums font-700">{{ flashRemaining }}</span>
          </span>
        </div>
        <div class="mt-1.5 flex items-baseline gap-2">
          <span class="heading-font text-[22px] font-700" :class="product.flash_sale ? 'text-[#EE4D2D]' : 'text-brand-teal'">{{ formatRupiah(displayPrice) }}</span>
          <span v-if="product.sale_price != null" class="text-[14px] text-muted line-through">{{ formatRupiah(product.price) }}</span>
        </div>
        <div class="mt-1 flex items-center gap-2">
          <StarRating :rating="product.rating" :count="product.review_count" />
        </div>

        <!-- Bentuk (chip teks, tanpa swatch — mudah dibaca & varian manual cukup nama) -->
        <div v-if="product.colors.length" class="mt-4">
          <p class="mb-2 text-[13px] font-600 text-ink">Bentuk: <span class="text-muted">{{ selectedColor }}</span></p>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="c in product.colors"
              :key="c.name"
              class="tap rounded-full border-2 px-4 py-2 text-[14px] font-600"
              :class="selectedColor === c.name ? 'border-brand-teal bg-brand-teal text-white' : 'border-line text-ink'"
              @click="selectedColor = c.name; selectedSize = ''"
            >{{ c.name }}</button>
          </div>
        </div>

        <!-- Kemasan -->
        <div class="mt-4">
          <div class="mb-2 flex items-center justify-between">
            <p class="text-[13px] font-600 text-ink">Kemasan</p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="s in sizesForColor"
              :key="s.size"
              class="tap min-w-12 rounded-full border-2 px-4 py-2 text-[14px] font-600"
              :class="selectedSize === s.size ? 'border-brand-teal bg-brand-teal text-white' : !sizeAvailable(s.size) ? 'border-line text-muted line-through opacity-50' : 'border-line text-ink'"
              :disabled="!sizeAvailable(s.size)"
              @click="selectedSize = s.size"
            >{{ s.size }}</button>
          </div>
        </div>

        <!-- Deskripsi -->
        <div class="mt-5">
          <h2 class="mb-1 text-[14px] font-700 text-ink">Deskripsi</h2>
          <p class="whitespace-pre-line text-[13px] leading-relaxed text-muted" :class="!descExpanded && 'line-clamp-3'">{{ product.description }}</p>
          <button v-if="product.description?.length > 120" class="mt-1 text-[12px] font-600 text-brand-teal" @click="descExpanded = !descExpanded">{{ descExpanded ? 'Tutup' : 'Baca selengkapnya' }}</button>
        </div>

        <!-- Komposisi & penyimpanan -->
        <div class="mt-4 rounded-md bg-surface p-3 shadow-card">
          <h3 class="mb-1 text-[13px] font-700 text-ink">Komposisi &amp; Penyimpanan</h3>
          <p class="text-[13px] text-muted"><span class="font-600 text-ink">Komposisi:</span> {{ product.material }}</p>
          <p class="text-[13px] text-muted"><span class="font-600 text-ink">Penyimpanan:</span> {{ product.care_instructions }}</p>
        </div>

        <!-- Estimasi pengiriman -->
        <div class="mt-4 rounded-md bg-surface p-3 shadow-card">
          <h3 class="mb-1 text-[13px] font-700 text-ink">Estimasi Pengiriman</h3>
          <p class="text-[13px] text-muted">Masukkan kota tujuan untuk melihat estimasi ongkir saat checkout.</p>
        </div>

        <!-- WhatsApp -->
        <a :href="waHref" target="_blank" rel="noopener" class="tap mt-4 flex items-center justify-center gap-2 rounded-full border border-[#25D366] py-2.5 text-[13px] font-700 text-[#25D366]" @click="track('click_whatsapp', { location: 'product_detail' })">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12.05 21.785h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884" /></svg>
          Tanya produk ini
        </a>
      </div>

      <!-- Produk serupa -->
      <section v-if="related.length" class="mt-6">
        <h2 class="heading-font mb-3 px-3 text-[16px] font-700 text-ink">Produk Serupa</h2>
        <div class="no-scrollbar flex gap-3 overflow-x-auto px-3 pb-1">
          <div v-for="(p, i) in related" :key="p.id" class="w-[45%] max-w-[170px] shrink-0">
            <ProductCard :product="p" :index="i" />
          </div>
        </div>
      </section>

      <!-- Sticky bar: duduk DI ATAS bottom nav (var(--bottom-bar-h)), bukan menumpuk -->
      <div class="fixed inset-x-0 bottom-[var(--bottom-bar-h)] z-30 mx-auto w-full max-w-[520px] border-t border-line bg-surface px-3 py-2.5 lg:bottom-0" :class="{ shake: shaking }">
        <div class="flex gap-2.5">
          <button class="tap flex-1 rounded-full border-2 border-brand-yellow-deep bg-white py-3 text-[14px] font-700 text-ink" @click="addToCart">Tambah ke Keranjang</button>
          <button class="tap flex-1 rounded-full bg-brand-teal py-3 text-[14px] font-700 text-white" @click="buyNow">Beli Sekarang</button>
        </div>
      </div>
    </template>

    <EmptyState v-else class="pt-16 lg:pt-0" icon="box" title="Produk tidak ditemukan" description="Produk mungkin sudah tidak tersedia." action-label="Ke beranda" action-to="/" />
  </div>
</template>
