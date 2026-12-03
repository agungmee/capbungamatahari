<script setup lang="ts">
useHead({
  title: 'Kebijakan Retur — Cap Bunga Matahari',
  meta: [{ name: 'description', content: 'Kebijakan retur dan tukar barang Cap Bunga Matahari. Pengembalian 7 hari dengan proses mudah.' }],
});
const sections = [
  { h: 'Rentang waktu retur', p: 'Anda dapat mengembalikan atau menukar produk dalam 7 hari sejak barang diterima.' },
  { h: 'Kondisi barang', p: 'Kemasan masih segel utuh dan tanggal produksi sesuai pesanan. Makanan yang segelnya sudah dibuka tidak dapat diretur — aturan keamanan pangan melarang kami menerima kembali barang terbuka.' },
  { h: 'Cara melakukan retur', p: 'Hubungi kami via WhatsApp dengan nomor pesanan dan foto produk bermasalah. Kami akan memandu langkah pengembalian.' },
  { h: 'Penggantian ongkir', p: 'Jika botol pecah, kemasan bocor, atau salah kirim, kami menanggung ongkir pengembalian dan mengirim unit baru tanpa biaya.' },
  { h: 'Pengembalian dana', p: 'Setelah verifikasi selesai, dana dikembalikan dalam 3-5 hari kerja sesuai metode pembayaran.' },
];
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Kebijakan Retur" />
    <article class="space-y-4 p-4 text-[14px] leading-relaxed text-muted">
      <p>Kami ingin Anda puas dengan belanja di Cap Bunga Matahari. Berikut kebijakan retur dan tukar kami yang sederhana.</p>
      <section v-for="s in sections" :key="s.h">
        <h2 class="heading-font mb-1 text-[15px] font-700 text-ink">{{ s.h }}</h2>
        <p>{{ s.p }}</p>
      </section>
      <NuxtLink to="/kontak" class="tap inline-block rounded-full bg-brand-teal px-5 py-2.5 text-[13px] font-700 text-white">Hubungi kami</NuxtLink>
    </article>
  </div>
</template>
