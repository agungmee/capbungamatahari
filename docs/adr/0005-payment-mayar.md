# ADR-0005: Gateway pembayaran aktif — Mayar

- **Status:** Diterima (berlaku di produksi)
- **Konteks:** PRD §5.1 menyebut "Midtrans Snap atau Xendit (pilih salah satu)".
  Klien menyediakan akun Mayar (mayar.id) yang sudah terverifikasi — API key JWT
  aktif di production (`api.mayar.id` mengembalikan 200; sandbox `api.mayar.io`
  menolak key yang sama). Mayar menutup QRIS, VA bank, e-wallet, dan gerai mini
  market lewat satu halaman checkout, sehingga memenuhi daftar metode PRD.
- **Keputusan:** **Mayar sebagai gateway aktif** (`PAYMENT_GATEWAY=mayar` di
  produksi). Tiap order `payment_method: "mayar"` membuat **payment link**
  (`POST /hl/v2/products/payment-link/create`); id link disimpan sebagai
  `payments.gateway_transaction_id` dan URL checkout tampil di halaman
  pembayaran (tombol "Bayar Sekarang via Mayar", tab baru, polling status).
  Webhook `payment.received` didaftarkan sekali lewat
  `php artisan mayar:register-webhook` (URL ber-secret:
  `/api/v1/webhooks/payment/mayar/{MAYAR_WEB_TOKEN}`).
- **Verifikasi webhook (tiga lapis):** dokumentasi Mayar tidak menyediakan
  signature (praktik ekosistem mereka sendiri: repo `mayarid/*` memakai
  *unguessable secret path*). Lapisan yang dipasang:
  1. **Secret path** — URL terdaftar berbentuk
     `/api/v1/webhooks/payment/mayar/{MAYAR_WEB_TOKEN}`, dievaluasi dengan
     `hash_equals`; path tanpa secret mengembalikan 404;
  2. `data.productId` (UUID acak yang hanya diketahui akun kita) harus sama
     dengan id payment link tersimpan untuk order tersebut;
  3. `data.amount` harus sama persis dengan total order.
  Idempoten: retry webhook mengembalikan `200` dengan `idempotent: true` tanpa
  mengurangi stok dua kali (id link dipertahankan — transaction id Mayar hanya
  disimpan di `raw_payload`).
- **Batasan API Mayar:** `expiredAt` dan `notes` maksimal 24 karakter;
  `expiredAt` harus format UTC `YYYY-MM-DDTHH:mm:ss.sssZ`.
- **Mode lain tetap ada:** `manual` (transfer bank toko + endpoint simulasi
  non-produksi) dan `midtrans` (Snap, bila diaktifkan kelak) tidak dihapus —
  cukup ganti env.
- **Konsekuensi:** transaksi diproses Mayar (fee per gateway); order kedaluwarsa
  60 menit bila tak dibayar (link ikut kedaluwarsa via `expiredAt`); pembayaran
  manual via WhatsApp tetap mungkin dengan memilih metode transfer bank.
