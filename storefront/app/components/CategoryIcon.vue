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
  <svg v-else :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="#2A2925" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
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
    <!-- sachet / standing pouch -->
    <template v-else-if="name === 'sachet'">
      <path d="M7 7h10l1 13H6z" /><path d="M7 7V5h10v2" /><path d="M12 10v4M10 12h4" />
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
