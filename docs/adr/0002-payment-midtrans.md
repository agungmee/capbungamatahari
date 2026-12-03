# ADR-0002: Gateway pembayaran — Midtrans

- **Status:** Diterima (konfigurasi via env, bisa ditukar)
- **Konteks:** PRD §5.1 menyebut "Midtrans Snap atau Xendit (pilih salah satu)"; §18 butuh keputusan sebelum MVP.
- **Keputusan:** **Midtrans** sebagai gateway utama (Snap + VA + QRIS + e-wallet + kartu dalam satu integrasi). Driver dibungkus interface `PaymentGateway`, jadi Xendit bisa ditambahkan tanpa menyentuh checkout.
- **Mode lokal:** `PAYMENT_GATEWAY=manual` — instruksi transfer bank toko + endpoint `POST /orders/{orderNumber}/simulate-payment` (non-production) untuk demo dan QA.
- **Alasan:** Midtrans menutup seluruh metode bayar PRD (VA, e-wallet, QRIS, kartu, dengan opsi tokenisasi) dengan satu API; verifikasi signature SHA512 + idempotency webhook dipenuhi.
- **Konsekuensi:** Butuh akun Midtrans (sandbox dulu) — daftarkan di §18 no. 2; biaya transaksi per gateway.
