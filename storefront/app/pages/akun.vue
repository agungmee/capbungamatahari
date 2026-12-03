<script setup lang="ts">
/**
 * Wrapper rute akun: tanpa isi sendiri — hanya pemegang <NuxtPage> agar
 * anaknya (/akun/alamat) benar-benar dirender. Sebelumnya akun.vue
 * menampilkan konten profil di SEMUA rute anak (tanpa NuxtPage), jadi
 * /akun/alamat selalu membalik ke halaman akun.
 */
</script>

<template>
  <NuxtPage />
</template>
