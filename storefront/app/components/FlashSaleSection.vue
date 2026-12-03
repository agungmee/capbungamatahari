<script setup lang="ts">
/**
 * Section Flash Sale ala Shopee: header gradien oranye dengan judul besar +
 * hitung mundur, lalu slider kartu horizontal (mobile & desktop).
 * Countdown berjalan di client (hindari hydration mismatch: SSR placeholder).
 */
import type { FlashSaleItem } from '@cbm/shared';
import { formatRupiah } from '@cbm/shared';

const props = defineProps<{
  campaign: { id: number; name: string; ends_at: string | null };
  items: FlashSaleItem[];
}>();

const track = ref<HTMLElement | null>(null);
const remaining = ref<{ h: string; m: string; s: string } | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;

function tick(): void {
  if (!props.campaign.ends_at) {
    remaining.value = null;
    return;
  }
  const diff = new Date(props.campaign.ends_at).getTime() - Date.now();
  const clamped = Math.max(0, diff);
  const pad = (n: number): string => String(n).padStart(2, '0');
  remaining.value = {
    h: pad(Math.floor(clamped / 3_600_000)),
    m: pad(Math.floor((clamped % 3_600_000) / 60_000)),
    s: pad(Math.floor((clamped % 60_000) / 1000)),
  };
}

onMounted(() => {
  tick();
  timer = setInterval(tick, 1000);
});

onUnmounted(() => {
  if (timer !== undefined) clearInterval(timer);
});

/** Persentase kuota terjual untuk progress bar (0–100). */
function soldPercent(item: FlashSaleItem): number {
  if (item.stock_limit <= 0) return 0;
  return Math.min(100, Math.round((item.sold / item.stock_limit) * 100));
}

function scrollByCard(direction: 1 | -1): void {
  const el = track.value;
  if (!el) return;
  const card = el.querySelector<HTMLElement>('[data-card]');
  const step = card ? card.offsetWidth + 10 : el.clientWidth * 0.8;
  el.scrollBy({ left: step * direction, behavior: 'smooth' });
}

/** Tampilan label kuota: "Terjual X" atau "Habis". */
function soldLabel(item: FlashSaleItem): string {
  return item.sold >= item.stock_limit ? 'Habis' : `Terjual ${item.sold}`;
}
</script>

<template>
  <section aria-label="Flash sale" class="px-3 lg:px-0">
    <div class="overflow-hidden rounded-2xl shadow-card">
      <!-- Header: judul besar + hitung mundur -->
      <div class="flex items-center justify-between gap-3 bg-gradient-to-r from-[#FF7337] to-[#EE4D2D] px-3 py-2.5 lg:px-5 lg:py-3">
        <div class="flex items-center gap-2">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor" class="shrink-0 text-white drop-shadow" aria-hidden="true">
            <path d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" />
          </svg>
          <div>
            <p class="heading-font text-[22px] leading-none font-900 tracking-tight text-white italic uppercase drop-shadow-sm lg:text-[30px]">
              Flash Sale
            </p>
            <p class="mt-0.5 text-[10px] font-600 text-white/85 lg:text-[11px]">{{ props.campaign.name }}</p>
          </div>
        </div>

        <div v-if="remaining" class="flex items-center gap-1.5">
          <span class="hidden text-[12px] font-600 text-white/90 sm:inline">Berakhir dalam</span>
          <span class="flex items-center gap-1" aria-live="off">
            <span class="rounded-md bg-black/70 px-1.5 py-0.5 text-[13px] font-700 text-white tabular-nums">{{ remaining.h }}</span>
            <span class="text-[13px] font-700 text-white">:</span>
            <span class="rounded-md bg-black/70 px-1.5 py-0.5 text-[13px] font-700 text-white tabular-nums">{{ remaining.m }}</span>
            <span class="text-[13px] font-700 text-white">:</span>
            <span class="rounded-md bg-black/70 px-1.5 py-0.5 text-[13px] font-700 text-white tabular-nums">{{ remaining.s }}</span>
          </span>
        </div>
      </div>

      <!-- Slider kartu -->
      <div class="relative bg-surface">
        <div
          ref="track"
          class="no-scrollbar flex snap-x snap-mandatory gap-2.5 overflow-x-auto px-3 py-3 lg:px-4"
        >
          <article
            v-for="item in props.items"
            :key="item.variant.id"
            data-card
            class="w-[42%] max-w-[170px] shrink-0 snap-start lg:w-[186px] lg:max-w-none"
          >
            <NuxtLink
              :to="`/produk/${item.product?.slug}`"
              class="group block rounded-xl focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
              :aria-label="`${item.product?.name} — ${formatRupiah(item.flash_price)}`"
            >
              <div class="relative overflow-hidden rounded-xl bg-paper">
                <img
                  v-if="item.image"
                  :src="item.image"
                  :alt="item.product?.name ?? ''"
                  loading="lazy"
                  class="aspect-square w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                />
                <span
                  class="absolute top-1.5 left-1.5 rounded-md bg-[#EE4D2D] px-1.5 py-0.5 text-[11px] font-700 text-white"
                >-{{ item.discount_percent }}%</span>
              </div>

              <p class="mt-1.5 line-clamp-2 min-h-[32px] text-[12px] leading-tight font-500 text-ink">
                {{ item.product?.name }}
              </p>

              <p class="mt-1 text-[15px] leading-none font-800 text-[#EE4D2D]">
                {{ formatRupiah(item.flash_price) }}
              </p>
              <p class="mt-0.5 text-[11px] text-muted line-through">
                {{ formatRupiah(item.original_price) }}
              </p>

              <!-- Progress kuota -->
              <div class="relative mt-1.5 h-[14px] overflow-hidden rounded-full bg-[#FFE1D6]">
                <div
                  class="h-full rounded-full bg-gradient-to-r from-[#FF9A6B] to-[#EE4D2D] transition-[width] duration-500"
                  :style="{ width: `${soldPercent(item)}%` }"
                />
                <span class="absolute inset-0 flex items-center justify-center text-[9px] font-700 text-white">
                  {{ soldLabel(item) }}
                </span>
              </div>
            </NuxtLink>
          </article>
        </div>

        <!-- Tombol geser (desktop) -->
        <template v-if="props.items.length > 4">
          <button
            type="button"
            aria-label="Geser ke kiri"
            class="absolute top-1/2 left-1 hidden h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-ink shadow-card transition hover:text-[#EE4D2D] focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none lg:flex"
            @click="scrollByCard(-1)"
          >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15.75 19.5L8.25 12l7.5-7.5" /></svg>
          </button>
          <button
            type="button"
            aria-label="Geser ke kanan"
            class="absolute top-1/2 right-1 hidden h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-ink shadow-card transition hover:text-[#EE4D2D] focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none lg:flex"
            @click="scrollByCard(1)"
          >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.25 4.5l7.5 7.5-7.5 7.5" /></svg>
          </button>
        </template>
      </div>
    </div>
  </section>
</template>
