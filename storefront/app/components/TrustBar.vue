<script setup lang="ts">
/**
 * Bar kepercayaan desktop (lg ke atas): 4 benefit dengan ikon bulat.
 * Mengulang pesan TrustBlock mobile dengan tata letak lebar.
 */
const benefits = [
  {
    title: 'Kemasan Tersegel',
    desc: 'Tanggal produksi & kedaluwarsa jelas di label',
    icon: 'leaf',
  },
  {
    title: 'Gratis Ongkir Min. Rp 300.000',
    desc: 'Berlaku untuk pengiriman ke seluruh Indonesia',
    icon: 'truck',
  },
  {
    title: 'Pembayaran Aman',
    desc: 'Transfer bank, e-wallet, QRIS, dan COD',
    icon: 'shield',
  },
];
</script>

<template>
  <section class="hidden lg:block" aria-label="Keunggulan belanja">
    <div class="grid grid-cols-3 gap-6">
      <div
        v-for="b in benefits"
        :key="b.title"
        class="flex items-center gap-4 rounded-2xl border border-black/5 bg-surface p-5 shadow-sm transition-shadow duration-200 hover:shadow-md"
      >
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-pastel-mint/50">
          <svg v-if="b.icon === 'leaf'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#3F6B4E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z" /><path d="M2 21c0-3 1.85-5.36 5.08-6" /></svg>
          <svg v-else-if="b.icon === 'truck'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#3F6B4E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="1" /><path d="M16 8h4l3 3v5h-7V8z" /><circle cx="5.5" cy="18.5" r="2.5" /><circle cx="18.5" cy="18.5" r="2.5" /></svg>
          <svg v-else width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#3F6B4E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" /></svg>
        </span>
        <div class="min-w-0">
          <p class="text-[14px] font-700 text-ink">{{ b.title }}</p>
          <p class="mt-0.5 text-[12px] text-muted-strong">{{ b.desc }}</p>
        </div>
      </div>
    </div>
  </section>
</template>
