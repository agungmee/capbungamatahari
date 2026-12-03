<script setup lang="ts">
import type { Banner } from '@cbm/shared';

/**
 * Carousel banner desktop (lg ke atas) — bingkai 2:1 yang lebih pendek dari
 * gambar 16:9 (object-cover memotong ±5% atas & bawah). Di beranda diletakkan
 * dalam grid bersama dua kartu promo di sisi kanan. Memakai logika carousel & data banner yang sama dengan
 * HeroCarousel mobile; otomatis berhenti saat prefers-reduced-motion.
 */
const props = defineProps<{ banners: Banner[] }>();

const index = ref(0);
const paused = ref(false);
const reduced = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;

const active = computed(() => props.banners[index.value] ?? null);

/** Geser slide mengikuti index aktif — tanpa ini carousel tak pernah berpindah. */
const slideStyle = computed(() => ({
  transform: `translateX(-${index.value * 100}%)`,
  transition: reduced.value ? 'none' : 'transform 500ms cubic-bezier(0.22,1,0.36,1)',
}));

function goTo(i: number) {
  index.value = i;
}

function next() {
  if (props.banners.length < 2) return;
  index.value = (index.value + 1) % props.banners.length;
}

function start() {
  stop();
  if (reduced.value || props.banners.length < 2) return;
  timer = setInterval(() => { if (!paused.value) next(); }, 5000);
}

function stop() {
  if (timer) { clearInterval(timer); timer = null; }
}

function pause() {
  paused.value = true;
  setTimeout(() => { paused.value = false; }, 8000);
}

onMounted(() => {
  reduced.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  start();
});
onBeforeUnmount(stop);
</script>

<template>
  <section
    v-if="banners.length"
    class="hidden h-full lg:block"
    aria-label="Banner utama"
    @mouseenter="paused = true"
    @mouseleave="paused = false"
  >
    <div class="relative h-full overflow-hidden rounded-3xl bg-surface shadow-card">
      <!-- Lapisan gambar: seluruh lebar, bergeser per slide -->
      <div class="flex" :style="slideStyle">
        <div
          v-for="b in banners"
          :key="b.id"
          class="w-full shrink-0 bg-surface"
          style="aspect-ratio: 2 / 1"
        >
          <!-- object-cover di bingkai 2:1: teks banner di tengah tetap utuh. -->
          <img
            :src="b.image"
            :alt="b.title"
            class="h-full w-full object-cover"
            width="1280"
            height="640"
            loading="eager"
            decoding="async"
          />
        </div>
      </div>

      <!-- Teks & tombol sengaja tidak ada: isi promo tertulis DI DALAM
           gambarnya. Carousel tetap bisa dinavigasi lewat dot. -->
      <div v-if="banners.length > 1" class="absolute bottom-4 left-1/2 flex -translate-x-1/2 gap-1.5" role="tablist" aria-label="Pilih banner">
        <button
          v-for="(b, i) in banners"
          :key="b.id"
          class="flex h-6 w-6 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:outline-none"
          :aria-label="`Banner ${i + 1}: ${b.title}`"
          :aria-selected="i === index"
          role="tab"
          @click="goTo(i)"
        >
          <span
            class="block h-2 rounded-full bg-white shadow-sm transition-all duration-300"
            :class="i === index ? 'w-8' : 'w-2 bg-white/60'"
          />
        </button>
      </div>
    </div>
  </section>
</template>
