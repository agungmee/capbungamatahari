# ADR-0004: Admin panel custom Vue 3 (tanpa template eksternal)

- **Status:** Diterima
- **Konteks:** PRD §10 mengizinkan admin dibangun dari template open source (kandidat: Vue Vben Admin, Soybean Admin) atau dari nol; template dipakai sebagai kerangka layout/tabel/form/auth.
- **Keputusan:** Bangun admin **custom** dengan Vue 3 + Vite + TypeScript + Tailwind, kerangka sendiri (sidebar, tabel, form, modal, auth guard).
- **Alasan:** Modul bisnis PRD (varian massal, transisi status berbasis aturan, RBAC 4 role, laporan) tetap 100% custom di kedua pendekatan; template besar menambah ±ratusan file, dependensi, dan konvensi yang harus dipelajari/maintenance, sementara kebutuhan admin di sini justru ringkas dan mengikuti design token brand yang sama dengan storefront.
- **Konsekuensi:** Komponen tabel/form/ditulis sendiri (sekali, dipakai semua modul); jika kelak butuh theme kompleks, template bisa diadopsi per-layar tanpa mengubah API.
