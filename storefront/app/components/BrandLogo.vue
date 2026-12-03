<script setup lang="ts">
/**
 * Logo Cap Bunga Matahari (SVG bunga matahari di /logo/cbm-logo.svg).
 *
 * `decorative` dipakai bila logo berdampingan dengan teks "Cap Bunga Matahari"
 * (header/footer) — alt kosong agar pembaca layar tak mengulang nama.
 * Tanpa itu logo jadi satu-satunya penanda, jadi alt "Cap Bunga Matahari".
 * Logo admin (pengaturan > Logo & Favicon) diprioritaskan bila sudah diunggah.
 */
withDefaults(defineProps<{ size?: number; mono?: boolean; decorative?: boolean }>(), {
  size: 32,
  mono: false,
  decorative: false,
});

const brand = useBrand();

/** File logo hilang/404 -> jatuh ke aset default toko (sekali, anti-loop). */
function onLogoError(event: Event): void {
  const el = event.currentTarget as HTMLImageElement;
  if (!el.src.endsWith('/logo/cbm-logo.svg')) {
    el.src = '/logo/cbm-logo.svg';
  }
}
</script>

<template>
  <!--
    mono: dipakai di atas latar gelap (footer). Logo berwarna kuning dengan
    inti coklat — beri chip putih agar warna asli tetap terbaca dan kontras
    terpenuhi, alih-alih memiringkan warna logo.
  -->
  <span
    class="inline-flex shrink-0 items-center justify-center overflow-hidden"
    :class="mono ? 'rounded-full bg-white p-1' : ''"
    :style="{ width: `${size}px`, height: `${size}px` }"
  >
    <img
      :src="brand.logo_url || '/logo/cbm-logo.svg'"
      :alt="decorative ? '' : 'Cap Bunga Matahari'"
      class="h-full w-full object-contain"
      width="445"
      height="416"
      decoding="async"
      @error="onLogoError"
    />
  </span>
</template>
