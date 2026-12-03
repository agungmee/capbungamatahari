<script setup lang="ts">
useHead({
  title: 'Panduan Menyimpan Produk — Cap Bunga Matahari',
  meta: [{ name: 'description', content: 'Cara menyimpan minyak, cuka, saus, dan bumbu instant agar awet sampai tanggal kedaluwarsa. Plus takaran kemasan untuk masak sehari-hari.' }],
});

const sections = [
  {
    h: 'Minyak & cuka (cair)',
    items: [
      'Simpan di tempat kering yang sejuk, jauh dari kompor dan sinar matahari langsung.',
      'Tutup rapat setelah dibuka; minyak goreng umumnya habiskan dalam 3 bulan.',
      'Endapan tipis pada cuka apel itu normal — kocok sebelum dipakai.',
    ],
  },
  {
    h: 'Saus & dressing (kemasan dibuka)',
    items: [
      'Saus botol cukup di suhu ruang; tutup rapat setelah dipakai.',
      'Mayones dan dressing krim wajib masuk kulkas — habiskan dalam 10 hari.',
      'Ambil dengan sendok bersih, jangan sendok bekas makan.',
    ],
  },
  {
    h: 'Bumbu masak instant',
    items: [
      'Bubuk: simpan di lemari kering, klip sachet yang sudah dibuka.',
      'Basah (ungkep, marinasi): simpan di kulkas, habiskan dalam 14 hari.',
      'Ambil dengan sendok kering — air mempercepat jamur.',
    ],
  },
];

const signs = [
  { h: 'Bau tengik', p: 'Tandanya minyak teroksidasi — jangan dipakai lagi, ganti yang baru.' },
  { h: 'Bau apek / warna memudar', p: 'Aroma bumbu sudah hilang; warna pudar berarti teroksidasi.' },
  { h: 'Menggumpal', p: 'Tandanya kemasan bumbu tidak kedap saat dibuka.' },
];

const portions = [
  { size: '100 gr', spoon: '± 6 sendok makan', porsi: '4-5 porsi masak' },
  { size: '250 gr', spoon: '± 15 sendok makan', porsi: '10-12 porsi masak' },
  { size: '500 gr', spoon: '± 30 sendok makan', porsi: '20-25 porsi masak' },
];
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Panduan Menyimpan" />
    <div class="space-y-4 p-4 text-[14px] leading-relaxed text-muted">
      <p>Produk dapur yang disimpan benar bertahan sampai tanggal kedaluwarsanya.</p>

      <section v-for="s in sections" :key="s.h" class="rounded-md bg-surface p-4 shadow-card">
        <h2 class="heading-font mb-2 text-[15px] font-700 text-ink">{{ s.h }}</h2>
        <ul class="list-disc space-y-1.5 pl-5">
          <li v-for="i in s.items" :key="i">{{ i }}</li>
        </ul>
      </section>

      <section class="rounded-md bg-surface p-4 shadow-card">
        <h2 class="heading-font mb-2 text-[15px] font-700 text-ink">Tanda produk sudah tidak layak</h2>
        <dl class="space-y-2">
          <div v-for="sg in signs" :key="sg.h">
            <dt class="font-600 text-ink">{{ sg.h }}</dt>
            <dd>{{ sg.p }}</dd>
          </div>
        </dl>
      </section>

      <section class="rounded-md bg-surface p-4 shadow-card">
        <h2 class="heading-font mb-2 text-[15px] font-700 text-ink">Takaran bumbu instant</h2>
        <table class="w-full text-left text-[13px]">
          <thead>
            <tr class="border-b border-line text-ink">
              <th class="py-2 font-700">Kemasan</th>
              <th class="py-2 font-700">Takaran</th>
              <th class="py-2 font-700">Cukup untuk</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in portions" :key="p.size" class="border-b border-line last:border-0">
              <td class="py-2 font-600 text-ink">{{ p.size }}</td>
              <td class="py-2">{{ p.spoon }}</td>
              <td class="py-2">{{ p.porsi }}</td>
            </tr>
          </tbody>
        </table>
        <p class="mt-3 text-[13px]">Untuk saus dan minyak, ikuti takaran pada resep masing-masing.</p>
      </section>
    </div>
  </div>
</template>
