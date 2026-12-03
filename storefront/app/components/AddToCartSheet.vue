<script setup lang="ts">
import type { ProductDetail, ProductCard as Product } from '@cbm/shared';
import { formatRupiah } from '@cbm/shared';
import { useCartStore } from '~/stores/cart';
import { useAuthStore } from '~/stores/auth';

const props = defineProps<{ product: Product | ProductDetail; modelValue: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [boolean]; added: [] }>();
const cart = useCartStore();
const auth = useAuthStore();

const detail = ref<ProductDetail | null>(null);
const selectedColor = ref('');
const selectedSize = ref('');
const adding = ref(false);

const variants = computed(() => (detail.value?.variants ?? []) as ProductDetail['variants']);
const colors = computed(() => {
  const set = new Map<string, string>();
  for (const v of variants.value) set.set(v.color, props.product.colors.find((c) => c.name === v.color)?.hex ?? '#ECD9C1');
  return [...set.entries()].map(([name, hex]) => ({ name, hex }));
});
const sizesForColor = computed(() =>
  variants.value.filter((v) => v.color === selectedColor.value).map((v) => ({ size: v.size, stock: v.stock, id: v.id, available: v.available })),
);

watch(() => props.modelValue, async (open) => {
  if (open && !detail.value) {
    try {
      const { data } = await apiFetch<ProductDetail>(`/products/${props.product.slug}`);
      detail.value = data;
      selectedColor.value = colors.value[0]?.name ?? '';
      selectedSize.value = '';
    } catch { /* fallback ke info kartu */ }
  }
});

const chosenVariant = computed(() =>
  variants.value.find((v) => v.color === selectedColor.value && v.size === selectedSize.value),
);

function sizeAvailable(size: string): boolean {
  const v = variants.value.find((x) => x.color === selectedColor.value && x.size === size);
  return !!v && v.available && v.stock > 0;
}

async function add() {
  if (!selectedSize.value) return;
  const variantId = chosenVariant.value?.id ?? sizesForColor.value.find((s) => s.size === selectedSize.value)?.id;
  if (!variantId) return;
  adding.value = true;
  try {
    await cart.add(variantId, 1);
    emit('update:modelValue', false);
    emit('added');
  } catch { /* toast handled in store */ } finally {
    adding.value = false;
  }
}
</script>

<template>
  <BottomSheet :model-value="modelValue" title="Pilih varian" @update:model-value="emit('update:modelValue', $event)">
    <div class="flex gap-3">
      <img :src="product.image" :alt="product.name" class="h-20 aspect-[3/4] shrink-0 rounded-md object-cover" width="60" height="80" />
      <div class="min-w-0">
        <p class="line-clamp-2 text-[13px] font-600 text-ink">{{ product.name }}</p>
        <p class="heading-font mt-1 text-[16px] font-700 text-brand-teal">
          {{ formatRupiah(chosenVariant ? (chosenVariant.sale_price ?? chosenVariant.price) : (product.sale_price ?? product.price)) }}
        </p>
      </div>
    </div>

    <div v-if="colors.length" class="mt-4">
      <p class="mb-2 text-[13px] font-600 text-ink">Bentuk</p>
      <div class="flex flex-wrap gap-2">
        <button
          v-for="c in colors"
          :key="c.name"
          class="tap flex items-center gap-1.5 rounded-full border-2 px-3 py-1.5 text-[13px]"
          :class="selectedColor === c.name ? 'border-brand-teal text-ink' : 'border-line text-muted'"
          @click="selectedColor = c.name; selectedSize = ''"
        >
          <span class="h-4 w-4 rounded-full border border-line" :style="{ backgroundColor: c.hex }" />
          {{ c.name }}
        </button>
      </div>
    </div>

    <div class="mt-4">
      <p class="mb-2 text-[13px] font-600 text-ink">Kemasan</p>
      <div class="flex flex-wrap gap-2">
        <button
          v-for="s in sizesForColor"
          :key="s.size"
          class="tap min-w-11 rounded-full border-2 px-4 py-2 text-[13px] font-600"
          :class="selectedSize === s.size ? 'border-brand-teal bg-brand-teal text-white' : !sizeAvailable(s.size) ? 'border-line text-muted line-through opacity-50' : 'border-line text-ink'"
          :disabled="!sizeAvailable(s.size)"
          @click="selectedSize = s.size"
        >{{ s.size }}</button>
      </div>
    </div>

    <button
      class="tap mt-5 w-full rounded-full py-3 text-[15px] font-700 text-white"
      :class="selectedSize ? 'bg-brand-teal active:bg-brand-teal-dark' : 'bg-muted'"
      :disabled="!selectedSize || adding"
      @click="add"
    >
      {{ selectedSize ? 'Tambah ke Keranjang' : 'Pilih kemasan dulu' }}
    </button>
  </BottomSheet>
</template>
