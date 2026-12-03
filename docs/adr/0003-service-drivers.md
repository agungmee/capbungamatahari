# ADR-0003: Driver layanan eksternal & environment lokal

- **Status:** Diterima
- **Konteks:** PRD §5.1 meminta Redis, API ongkir (RajaOngkir), dan WhatsApp Business API. Lingkungan dev lokal tidak memiliki ketiganya, dan akun produksi belum ada (PRD §17/§18).
- **Keputusan:** Semua layanan eksternal dibungkus **interface driver** dengan pilihan env, agar kode produksi tetap nyata dan lokal tetap jalan:

| Layanan | Driver lokal (default) | Driver produksi |
|---|---|---|
| Cache/queue/session | `database` | `redis` |
| Ongkir | `flat` (tarif per kurir di tabel `shipping_rates`) | `rajaongkir` |
| OTP WhatsApp | `log` (+ `dev_otp` di response saat `APP_ENV=local`) | `whatsapp` (Cloud API) |
| Pembayaran | `manual` (+ simulate-payment non-prod) | `midtrans` |

- **Alasan:** Tidak ada mock yang tertinggal di jalur produksi — driver produksi diimplementasikan penuh dan aktif otomatis begitu env terisi; jalur lokal tetap teruji end-to-end.
- **Konsekuensi:** Setelah akun Midtrans/RajaOngkir/WhatsApp tersedia, cukup isi env + ganti default; tarif flat harus diselaraskan dengan tarif asli selama masa transisi.
