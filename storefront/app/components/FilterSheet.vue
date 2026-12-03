<script setup lang="ts">
import { SORT_OPTIONS } from '@cbm/shared';

export interface ProductFilters {
  size: string;
  color: string;
  price_min: string;
  price_max: string;
  in_stock: string;
  sort: string;
}

const props = defineProps<{ modelValue: boolean; model: ProductFilters }>();
const emit = defineEmits<{ 'update:modelValue': [boolean]; 'apply': [] }>();

/** Kemasan yang tersedia di katalog. */
const PACKS = ['100 gr', '250 gr', '500 gr', '250 ml', '500 ml', '1 L', '2 L', '5 L'];
/** Bentuk jual: nilai field color pada varian. */
const FORMS = [
  { name: 'Cair', hex: '#E8C46A' },
  { name: 'Kental', hex: '#F0DFB8' },
  { name: 'Basah', hex: '#D96A4F' },
  { name: 'Bubuk', hex: '#EFD9A6' },
];

const draft = ref<ProductFilters>({ ...props.model });
watch(() => props.model, (v) => { draft.value = { ...v }; }, { deep: true });
watch(() => props.modelValue, (open) => { if (open) draft.value = { ...props.model }; });

function toggle(key: keyof ProductFilters, value: string) {
  draft.value[key] = draft.value[key] === value ? '' : value;
}
function reset() {
  draft.value = { size: '', color: '', price_min: '', price_max: '', in_stock: '', sort: 'terbaru' };
}
function apply() {
  emit('update:modelValue', false);
  emit('apply');
}

const pricePresets = [
  { label: '< Rp 25rb', min: '', max: '25000' },
  { label: 'Rp 25-75rb', min: '25000', max: '75000' },
  { label: '> Rp 75rb', min: '75000', max: '' },
];
function applyPrice(p: { min: string; max: string }) {
  draft.value.price_min = p.min;
  draft.value.price_max = p.max;
}
</script>

<template>
  <BottomSheet :model-value="modelValue" title="Filter & Urutkan" @update:model-value="emit('update:modelValue', $event)">
    <p class="mb-2 text-[13px] font-600 text-ink">Urutkan</p>
    <div class="mb-4 flex flex-wrap gap-2">
      <button
        v-for="s in SORT_OPTIONS"
        :key="s.key"
        class="tap rounded-full border-2 px-3 py-1.5 text-[13px]"
        :class="draft.sort === s.key ? 'border-brand-teal bg-brand-teal text-white' : 'border-line text-ink'"
        @click="draft.sort = s.key"
      >{{ s.label }}</button>
    </div>

    <p class="mb-2 text-[13px] font-600 text-ink">Bentuk</p>
    <div class="mb-4 flex flex-wrap gap-3">
      <button
        v-for="c in FORMS"
        :key="c.name"
        class="tap flex items-center gap-2 rounded-full border-2 py-1.5 pl-1.5 pr-3 text-[13px]"
        :class="draft.color === c.name ? 'border-brand-teal bg-brand-teal text-white' : 'border-line text-ink'"
        @click="toggle('color', c.name)"
      >
        <span class="h-5 w-5 rounded-full border border-black/10" :style="{ backgroundColor: c.hex }" aria-hidden="true" />
        {{ c.name }}
      </button>
    </div>

    <p class="mb-2 text-[13px] font-600 text-ink">Kemasan</p>
    <div class="mb-4 flex flex-wrap gap-2">
      <button
        v-for="s in PACKS"
        :key="s"
        class="tap min-w-16 rounded-full border-2 px-3 py-1.5 text-[13px]"
        :class="draft.size === s ? 'border-brand-teal bg-brand-teal text-white' : 'border-line text-ink'"
        @click="toggle('size', s)"
      >{{ s }}</button>
    </div>

    <p class="mb-2 text-[13px] font-600 text-ink">Rentang Harga</p>
    <div class="mb-2 flex flex-wrap gap-2">
      <button
        v-for="p in pricePresets"
        :key="p.label"
        class="tap rounded-full border px-3 py-1.5 text-[12px]"
        :class="draft.price_min === p.min && draft.price_max === p.max ? 'border-brand-teal bg-brand-teal/10 text-brand-teal' : 'border-line text-ink'"
        @click="applyPrice(p)"
      >{{ p.label }}</button>
    </div>
    <div class="mb-4 flex items-center gap-2">
      <input v-model="draft.price_min" type="number" inputmode="numeric" placeholder="Min" class="w-full rounded-md border border-line px-3 py-2 text-[16px]" />
      <span class="text-muted">–</span>
      <input v-model="draft.price_max" type="number" inputmode="numeric" placeholder="Max" class="w-full rounded-md border border-line px-3 py-2 text-[16px]" />
    </div>

    <label class="mb-5 flex items-center gap-2 text-[13px] font-600 text-ink">
      <input v-model="draft.in_stock" true-value="1" false-value="" type="checkbox" class="h-5 w-5 accent-[#3F6B4E]" />
      Hanya tampilkan yang tersedia
    </label>

    <div class="sticky bottom-0 flex gap-3 bg-surface pt-2">
      <button class="tap flex-1 rounded-full border border-line py-3 text-[14px] font-700 text-ink" @click="reset">Reset</button>
      <button class="tap flex-[2] rounded-full bg-brand-teal py-3 text-[14px] font-700 text-white" @click="apply">Terapkan</button>
    </div>
  </BottomSheet>
</template>
