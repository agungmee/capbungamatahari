<script setup lang="ts">
withDefaults(
  defineProps<{ name: string; size?: number; image?: string | null }>(),
  { size: 30, image: null },
);
</script>

<template>
  <!-- Gambar ikon hasil upload admin diprioritaskan; kosong -> vektor bawaan -->
  <img
    v-if="image"
    :src="image"
    :alt="`Ikon ${name}`"
    :width="size"
    :height="size"
    class="object-contain"
    :style="{ width: `${size}px`, height: `${size}px` }"
    decoding="async"
  />
  <svg v-else :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <!-- ulekan (mangkuk ulek + pestle) -->
    <template v-if="name === 'ulekan'">
      <path d="M5 12h14a7 7 0 0 1-7 7 7 7 0 0 1-7-7z" /><path d="M4 12h16" /><path d="M15 9l4-5" />
    </template>
    <!-- cabai -->
    <template v-else-if="name === 'cabai'">
      <path d="M14 5c0 6-3 12-8 14" /><path d="M14 5c2-1 4-1 5 1" /><path d="M6 19c6 1 11-3 12-9" /><path d="M18 10c1.5 0 2.5 1 2.5 2.5S19.5 15 18 15" />
    </template>
    <!-- rempah utuh (batang kayu manis + biji) -->
    <template v-else-if="name === 'rempah'">
      <rect x="4" y="7" width="16" height="5" rx="2.5" transform="rotate(-12 12 9.5)" /><circle cx="8" cy="17" r="2" /><circle cx="15" cy="18" r="1.5" />
    </template>
    <!-- botol bumbu cair -->
    <template v-else-if="name === 'botol'">
      <path d="M10 3h4v3l2 3v11a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2V9l2-3z" /><path d="M8 13h8" />
    </template>
    <!-- botol saus (tutup ber-nozzle + tetes saus di label) -->
    <template v-else-if="name === 'saus'">
      <path d="M11 2h2l.5 3h-3z" /><path d="M9 5h6v3H9z" /><path d="M8.5 8h7l.5 2v10a2 2 0 0 1-2 2h-4.5a2 2 0 0 1-2-2V10z" /><path d="M12 12.5c1.2 1.4 1.8 2.3 1.8 3.1a1.8 1.8 0 0 1-3.6 0c0-.8.6-1.7 1.8-3.1z" />
    </template>
    <!-- minyak (tetes besar + kilap) -->
    <template v-else-if="name === 'minyak'">
      <path d="M12 3c3.5 4.2 6 7.6 6 10.5a6 6 0 0 1-12 0C6 10.6 8.5 7.2 12 3z" /><path d="M9.2 14.2a2.8 2.8 0 0 0 2.8 2.8" />
    </template>
    <!-- cuka (botol leher ramping + sumbat) -->
    <template v-else-if="name === 'cuka'">
      <path d="M11 2h2v2h-2z" /><path d="M10.5 4h3v4l2.5 3v8.5a2.5 2.5 0 0 1-2.5 2.5h-3A2.5 2.5 0 0 1 8 19.5V11l2.5-3z" /><path d="M8 15h8" />
    </template>
    <!-- sachet / pouch bumbu (tepi atas bergerigi) -->
    <template v-else-if="name === 'sachet'">
      <path d="M6 7l1.5-2 1.5 2 1.5-2 1.5 2 1.5-2 1.5 2 1.5-2L18 7v12a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1z" /><path d="M9 12h6M9 15h4" />
    </template>
    <!-- bubuk (sendok takar + taburan) -->
    <template v-else-if="name === 'bubuk'">
      <ellipse cx="10" cy="15" rx="5" ry="3.5" /><path d="M14 13l5-6" /><circle cx="18" cy="5" r="1" /><circle cx="21" cy="8" r="1" />
    </template>
    <!-- paket / hampers (kardus) -->
    <template v-else-if="name === 'paket'">
      <rect x="4" y="9" width="16" height="11" rx="1.5" /><path d="M4 9l2-4h12l2 4" /><path d="M12 9v11" /><path d="M9 5c0 2 3 4 3 4s3-2 3-4" />
    </template>
    <!-- default: ulekan -->
    <template v-else>
      <path d="M5 12h14a7 7 0 0 1-7 7 7 7 0 0 1-7-7z" /><path d="M4 12h16" /><path d="M15 9l4-5" />
    </template>
  </svg>
</template>
