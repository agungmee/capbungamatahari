# ADR-0001: Storefront Nuxt SSR (Opsi A)

- **Status:** Diterima
- **Konteks:** PRD §5.2 menyebut dua opsi: Vue SPA murni + prerender (Opsi B) atau Nuxt SSR (Opsi A), dan PRD mengasumsikan Opsi A sebagai default. Keputusan harus diambil sebelum sprint pertama.
- **Keputusan:** Pakai **Nuxt (Vue 3) dengan SSR** untuk halaman publik (home, kategori, produk, halaman statis) dan CSR untuk area akun/checkout di dalam app yang sama.
- **Alasan:** SEO katalog adalah kanal akuisisi utama toko (Google index produk/kategori); Opsi A tetap berbasis Vue sesuai stack PRD, tanpa dua build terpisah (prerender pipeline) yang lebih rapuh.
- **Konsekuensi:** Butuh Node server di produksi (sudah disiapkan di `infra/docker-compose.yml`); data API tetap di Laravel — SSR hanya mempercepat first paint & indexing.
