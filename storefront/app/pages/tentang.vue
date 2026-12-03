<script setup lang="ts">
useHead({
  title: 'Tentang Cap Bunga Matahari — Bahan Dapur Nusantara',
  meta: [{ name: 'description', content: 'Mengenal Cap Bunga Matahari, toko saus, minyak, cuka, dan bumbu masak instant dengan kemasan tersegel berlabel.' }],
});
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Tentang Kami" />
    <article class="space-y-4 p-4 text-[14px] leading-relaxed text-muted">
      <div class="flex items-center gap-3">
        <BrandLogo :size="48" />
        <div><p class="heading-font text-[18px] font-700 text-ink">Cap Bunga Matahari</p><p class="text-[12px]">Bahan Dapur Nusantara</p></div>
      </div>
      <p>Cap Bunga Matahari lahir dari kebiasaan belanja dapur yang tak pernah berhenti: selalu ada saus yang mau habis, minyak yang harus disiapkan, dan bumbu yang harus praktis di malam hari. Kami mulai menyediakannya untuk keluarga sendiri, lalu pesanan tumbuh dari tetangga yang ikut memesan.</p>
      <h2 class="heading-font text-[16px] font-700 text-ink">Nilai Kami</h2>
      <ul class="list-disc space-y-1 pl-5">
        <li><span class="font-600 text-ink">Kemasan tersegel.</span> Tanggal produksi dan kedaluwarsa jelas di setiap botol, pouch, dan sachet.</li>
        <li><span class="font-600 text-ink">Jujur &amp; transparan.</span> Komposisi, berat kemasan, dan takaran terbuka di setiap halaman produk.</li>
        <li><span class="font-600 text-ink">Belanja nyaman.</span> Proses cepat dari HP, pembayaran lengkap, dan retur 7 hari.</li>
      </ul>
      <p>Katalog kami mencakup saus &amp; dressing, minyak, cuka, sampai bumbu masak instant — empat kategori, tanpa pilihan membingungkan.</p>
      <TrustBlock />
    </article>
  </div>
</template>
