<script setup lang="ts">
useHead({
  title: 'FAQ — Cap Bunga Matahari',
  meta: [{ name: 'description', content: 'Pertanyaan umum seputar belanja, pembayaran, pengiriman, dan retur di Cap Bunga Matahari.' }],
});

const q = ref('');
const openIdx = ref<number | null>(null);
const faqs = [
  { q: 'Bagaimana cara menyimpan produk agar awet?', a: 'Minyak & saus botol di tempat kering sejuk; mayones dan dressing setelah dibuka masuk kulkas; bumbu basah 14 hari; bumbu instant wajib diklip. Detail ada di Panduan Simpan.' },
  { q: 'Metode pembayaran apa saja yang tersedia?', a: 'Kami menerima transfer bank (BCA, Mandiri, BNI, BRI, Permata), e-wallet (GoPay, OVO, DANA, ShopeePay), QRIS, dan COD di area tertentu.' },
  { q: 'Berapa lama pesanan diproses?', a: 'Pesanan yang sudah dibayar diproses dalam 1-2 hari kerja. Estimasi pengiriman mengikuti ekspedisi yang Anda pilih.' },
  { q: 'Apakah bisa retur atau tukar?', a: 'Bisa. Kami menerima retur atau tukar dalam 7 hari dengan kondisi barang masih baru. Lihat Kebijakan Retur untuk detail.' },
  { q: 'Bagaimana cara melacak pesanan?', a: 'Masuk ke akun, buka menu Pesanan, pilih pesanan untuk melihat status, timeline, dan nomor resi.' },
  { q: 'Apakah semua produk berlabel tanggal kedaluwarsa?', a: 'Ya. Setiap botol, pouch, dan sachet punya tanggal produksi serta kedaluwarsa tercetak jelas. Komposisi lengkap tertera di setiap halaman produk.' },
];

const filtered = computed(() => {
  const term = q.value.trim().toLowerCase();
  if (!term) return faqs;
  return faqs.filter((f) => f.q.toLowerCase().includes(term) || f.a.toLowerCase().includes(term));
});
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="FAQ" :search="false" />
    <div class="p-3">
      <SearchBar v-model="q" placeholder="Cari pertanyaan..." />
      <div class="mt-3 space-y-2">
        <div v-for="(f, i) in filtered" :key="i" class="overflow-hidden rounded-md bg-surface shadow-card">
          <button class="flex w-full items-center justify-between gap-2 p-3 text-left" @click="openIdx = openIdx === i ? null : i">
            <span class="text-[13px] font-600 text-ink">{{ f.q }}</span>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6B7B7C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 transition-transform duration-200" :class="openIdx === i ? 'rotate-180' : ''"><path d="M6 9l6 6 6-6" /></svg>
          </button>
          <div v-show="openIdx === i" class="px-3 pb-3 text-[13px] leading-relaxed text-muted">{{ f.a }}</div>
        </div>
      </div>
      <p v-if="!filtered.length" class="py-8 text-center text-[13px] text-muted">Tidak ada pertanyaan yang cocok.</p>
    </div>
  </div>
</template>
