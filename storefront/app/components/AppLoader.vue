<script setup lang="ts">
// Loader penuh aplikasi (PRD §8.4): logo SVG, latar kuning, stroke-draw + breathe.
</script>

<template>
  <div
    class="fixed inset-0 z-[9999] flex items-center justify-center bg-brand-yellow loader-leave"
    role="status"
    aria-label="Memuat Cap Bunga Matahari"
  >
    <div class="loader-breath">
      <img
        src="/logo/cbm-logo.svg"
        alt=""
        width="445"
        height="416"
        class="loader-fade h-36 w-36 object-contain"
      />
    </div>
  </div>
</template>

<style scoped>
/* Logo kini raster (PNG resmi), jadi stroke-draw diganti fade + breathe. */
.loader-fade { opacity: 0; animation: fadein 400ms var(--ease-out-soft, cubic-bezier(0.22,1,0.36,1)) 150ms forwards; }
@keyframes fadein { to { opacity: 1; } }

.loader-breath { animation: breathe 1.6s ease-in-out 900ms infinite; transform-origin: center; }
@keyframes breathe { 0%,100% { transform: scale(1); } 50% { transform: scale(1.04); } }

.loader-leave { animation: leave 300ms ease forwards; }
@keyframes leave { to { transform: scale(0.96); opacity: 0; } }

@media (prefers-reduced-motion: reduce) {
  .loader-fade { opacity: 1; animation: none; }
  .loader-breath { animation: none; }
  .loader-leave { animation: none; }
}
</style>
