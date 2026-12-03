<script setup lang="ts">
import type { Banner } from '@cbm/shared';

const props = defineProps<{ banners: Banner[] }>();
const index = ref(0);
const paused = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;
const reduced = ref(false);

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

onMounted(() => {
  reduced.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  start();
});
onBeforeUnmount(stop);

function onTouch() {
  paused.value = true;
  setTimeout(() => { paused.value = false; }, 8000);
}

const slideStyle = computed(() => ({
  transform: `translateX(-${index.value * 100}%)`,
  transition: reduced.value ? 'none' : 'transform 500ms cubic-bezier(0.22,1,0.36,1)',
}));
</script>

<template>
  <section
    v-if="banners.length"
    class="relative mx-3 overflow-hidden rounded-2xl bg-surface shadow-card lg:hidden"
    @touchstart.passive="onTouch"
    @mousedown="onTouch"
  >
    <div class="flex" :style="slideStyle">
      <NuxtLink
        v-for="b in banners"
        :key="b.id"
        :to="b.link || '/'"
        class="relative block w-full shrink-0 bg-surface"
        style="aspect-ratio: 2 / 1"
        :aria-label="b.title"
      >
        <!-- Tidak ada teks overlay: isi promo tertulis DI DALAM gambarnya.
             Bingkai 2:1 (lebih pendek dari gambar 16:9) dengan object-cover:
             gambar 16:9 terpotong ±5% atas & bawah — letakkan teks/logo
             banner di area tengah 90% tinggi gambar. -->
        <img
          :src="b.image"
          :alt="b.title"
          class="h-full w-full object-cover"
          width="800"
          height="400"
          loading="eager"
          decoding="async"
        />
      </NuxtLink>
    </div>
    <div v-if="banners.length > 1" class="absolute bottom-2.5 left-1/2 flex -translate-x-1/2 gap-1.5">
      <button
        v-for="(b, i) in banners"
        :key="b.id"
        class="h-1.5 rounded-full transition-all duration-300"
        :class="i === index ? 'w-5 bg-white' : 'w-1.5 bg-white/60'"
        :aria-label="`Banner ${i + 1}`"
        @click="goTo(i)"
      />
    </div>
  </section>
</template>
