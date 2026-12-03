<script setup lang="ts">
defineProps<{ error: { statusCode?: number } }>();
</script>

<template>
  <div class="flex min-h-dvh flex-col items-center justify-center gap-4 bg-bg px-8 text-center">
    <BrandLogo :size="72" />
    <h1 class="heading-font text-[22px] font-700 text-ink">{{ error?.statusCode === 404 ? 'Halaman tidak ditemukan' : 'Terjadi kesalahan' }}</h1>
    <p class="max-w-[280px] text-[14px] text-muted">
      {{ error?.statusCode === 404 ? 'Halaman yang Anda cari tidak ada atau sudah dipindahkan.' : 'Maaf, terjadi kesalahan. Coba lagi sebentar lagi.' }}
    </p>
    <NuxtLink to="/" class="tap rounded-full bg-brand-teal px-6 py-3 text-[14px] font-700 text-white">Ke Beranda</NuxtLink>
  </div>
</template>
