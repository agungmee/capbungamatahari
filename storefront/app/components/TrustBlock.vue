<script setup lang="ts">
const items = [
  { icon: 'leaf', title: 'Label jelas', desc: 'Tanggal produksi & kedaluwarsa' },
  { icon: 'shield', title: 'Pembayaran aman', desc: 'Bank, e-wallet, QRIS & COD' },
];
</script>

<template>
  <section class="px-3">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <div v-for="it in items" :key="it.title" class="flex items-center gap-3 rounded-md bg-surface p-3 shadow-card">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-pastel-mint/50">
          <svg v-if="it.icon === 'leaf'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z" /><path d="M2 21c0-3 1.85-5.36 5.08-6" /></svg>
          <svg v-else width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#6B4226" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" /></svg>
        </span>
        <div class="min-w-0">
          <p class="text-[13px] font-700 text-ink">{{ it.title }}</p>
          <p class="text-[11px] text-muted">{{ it.desc }}</p>
        </div>
      </div>
    </div>
  </section>
</template>
