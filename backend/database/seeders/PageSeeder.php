<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Halaman statis: Tentang, Panduan Simpan, Kebijakan Retur, FAQ
 * (accordion), Kontak. Body markdown ringan, konteks toko bumbu.
 */
class PageSeeder extends Seeder
{
    public function run(): void
    {
        $authorId = User::where('email', 'admin@cbm.example')->value('id');

        $pages = [
            [
                'slug' => 'tentang',
                'title' => 'Tentang Cap Bunga Matahari',
                'body' => <<<'MD'
# Tentang Cap Bunga Matahari

**Cap Bunga Matahari** lahir dari kebiasaan belanja dapur yang tak pernah berhenti:
selalu ada saus yang mau habis, minyak yang harus disiapkan, dan bumbu yang harus
praktis di malam hari. Kami mulai menyediakan kebutuhan dapur itu untuk keluarga
sendiri, lalu tetangga ikut memesan. Dari mulut ke mulut, pesanan tumbuh sampai
akhirnya kami buka toko dan gudang pengemasan sendiri.

## Yang kami pegang

- **Kemasan tersegel dan berlabel.** Setiap produk punya tanggal produksi dan
  kedaluwarsa yang jelas — tidak ada barang tanpa identitas di rak kami.
- **Pilihan jujur untuk dapur.** Saus, minyak, cuka, dan bumbu masak instant yang
  kami sendiri pakai tiap hari; kalau rasanya cocok di lidah kami, baru kami jual.
- **Isi sesuai label.** Tidak menimbang kurang, tidak menambah air. Berat kemasan
  tertulis apa adanya.
- **Siap kirim ke seluruh Indonesia.** Botol dan pouch dibalut bubble wrap ganda
  agar tumpah dan pecah di perjalanan bisa dihitung jarang.

## Perjalanan kami

- **2019** — Mulai dari dapur rumah, menjual saus dan minyak belanjaan ke tetangga sekitar.
- **2021** — Buka toko di Jl. Contoh Alamat No. 123 dan mulai melayani pengiriman
  ke seluruh Indonesia.
- **2023** — Menambah lini bumbu masak instant, mulai dipasok ke warung dan
  katering kecil.
- **2026** — Meluncurkan toko online kami agar stok dapur tidak pernah
  kehabisan, kapan pun dan dari mana pun.

Terima kasih sudah memasak bersama kami. Setiap pesanan membantu pemasok dan
pengrajin bumbu kecil di berbagai penjuru negeri terus berjualan.

Salam hangat,
**Tim Cap Bunga Matahari**
MD,
            ],
            [
                'slug' => 'panduan-simpan',
                'title' => 'Panduan Menyimpan Produk',
                'body' => <<<'MD'
# Panduan Menyimpan Produk

Produk dapur yang disimpan benar bertahan sampai tanggal kedaluwarsanya dan rasanya
tidak berubah lebih awal.

## Minyak & cuka (cair)

- Simpan di tempat kering yang sejuk, jauh dari kompor dan sinar matahari langsung.
- Tutup rapat setelah dibuka; untuk minyak goreng, habiskan sesuai label (umumnya
  3 bulan setelah kemasan dibuka).
- Endapan tipis pada cuka apel itu normal — kocok sebelum dipakai.

## Saus & dressing (kemasan dibuka)

- Saus botol (tomat, sambal, kecap) cukup di suhu ruang; tutup rapat setelah dipakai.
- Mayones dan dressing krim wajib **masuk kulkas** setelah dibuka — habiskan dalam
  10 hari supaya tidak asam.
- Jangan celupkan sendok bekas makan ke dalam botol; ambil dengan sendok bersih.

## Bumbu masak instant (bubuk & basah)

- Bubuk: simpan di lemari kering dengan klip pada kemasan sachet supaya tidak lembap.
- Basah (ungkep, marinasi): simpan di kulkas, habiskan dalam **14 hari**.
- Ambil dengan sendok kering — air mempercepat jamur pada bumbu basah.

## Tanda produk sudah tidak layak pakai

- Bau tengik pada minyak — tandanya teroksidasi, jangan dipakai lagi.
- Bau apek atau warna memudar pada bumbu — aromanya sudah hilang.
- Menggumpal pada bubuk — kemasan tidak kedap saat dibuka.

| Kemasan | Takaran | Cukup untuk |
|---|---|---|
| 100 gr | ± 6 sendok makan | 4-5 porsi masak |
| 250 gr | ± 15 sendok makan | 10-12 porsi masak |
| 500 gr | ± 30 sendok makan | 20-25 porsi masak |

Takaran di atas khusus bumbu masak instant — untuk saus dan minyak, ikuti
takaran pada resep masing-masing.
MD,
            ],
            [
                'slug' => 'kebijakan-retur',
                'title' => 'Kebijakan Retur',
                'body' => <<<'MD'
# Kebijakan Retur & Penukaran

Belanja di Cap Bunga Matahari harusnya tanpa khawatir. Bila produk yang sampai tidak
sesuai, kami siap membantu.

## Masa retur

Anda dapat mengajukan retur atau penukaran dalam **7 hari kalender** sejak paket
diterima.

## Syarat produk yang bisa diretur

- Kemasan masih segel utuh, belum dibuka, dan tanggal produksi sesuai pesanan.
- Terdapat cacat pengiriman: botol pecah, kemasan bocor, atau label terkelupas.
- Salah kirim jenis atau kemasan dibanding pesanan Anda.

## Yang tidak bisa diretur

- Makanan/minuman yang kemasannya sudah dibuka — aturan keamanan pangan tidak
  mengizinkan kami menerima kembali barang yang sudah terbuka.
- Produk yang disimpan tidak sesuai panduan (terpapar panas/malam lembap) sehingga
  rusak sendiri.
- Produk diskon akhir dengan catatan "no retur" pada halaman produk.

## Cara mengajukan retur

1. Chat WhatsApp **0851-7305-6635** dengan nomor pesanan dan foto produk bermasalah.
2. Kami verifikasi maksimal 1x24 jam kerja.
3. Untuk kerusakan akibat pengiriman, kami ganti unit baru tanpa biaya — foto
   cukup sekali, tanpa perlu mengembalikan barang.
4. Pengembalian dana (bila diminta) diproses maksimal 3 hari kerja ke rekening asal.

## Catatan penting

Stok bumbu kami diproduksi per batch. Bila varian yang Anda pesan kehabisan stok,
kami tawarkan penukaran ke kemasan lain dengan nilai setara, atau pengembalian dana
penuh — pilihan ada di tangan Anda.
MD,
            ],
            [
                'slug' => 'faq',
                'title' => 'Pertanyaan yang Sering Diajukan',
                'body' => <<<'MD'
# Pertanyaan yang Sering Diajukan

Temukan jawaban cepat di bawah ini. Tidak menemukan jawaban? Chat kami lewat WhatsApp.

## Pesanan & Pembayaran

### Bagaimana cara memesan?
Pilih produk dan kemasannya, masukkan ke keranjang, lalu lanjut ke checkout. Pilih
alamat, kurir, dan metode pembayaran, kemudian bayar dalam 60 menit agar pesanan
diproses.

### Pembayaran sudah lewat 60 menit, bagaimana?
Pesanan otomatis kedaluwarsa dan stok dilepas. Anda bisa memesan ulang kapan saja;
harga dan stok menyesuaikan saat pemesanan baru.

### Metode pembayaran apa saja yang tersedia?
Transfer bank (BCA, Mandiri, BNI, BRI), e-wallet (GoPay, OVO, DANA, ShopeePay), QRIS.
Pesanan baru dikirim setelah pembayaran kami konfirmasi.

## Pengiriman

### Berapa lama pesanan sampai?
JNE REG, J&T EZ, dan SiCepat ECO rata-rata 3-4 hari kerja untuk Jabodetabek dan
Jawa. Wilayah lain bisa 5-7 hari kerja. Untuk Jabodetabek, reguler biasanya 1-2 hari.

### Bagaimana melacak pesanan?
Masuk ke akun, buka **Pesanan Saya**, lalu pilih pesanan untuk melihat nomor resi dan
status pengiriman terkini.

### Apakah bisa kirim ke luar Jabodetabek?
Bisa! Kami melayani pengiriman ke seluruh Indonesia. Ongkos kirim dihitung otomatis
berdasarkan berat paket dan tujuan.

### Apakah botol dan kemasan cair aman dalam perjalanan jauh?
Aman. Botol dan pouch dilapisi bubble wrap ganda sebelum dikirim; bila ternyata ada
yang tumpah atau pecah di perjalanan, kami ganti unit baru tanpa biaya.

## Produk & Penyimpanan

### Berapa lama produk bertahan?
Minyak dan saus botol umumnya 3 bulan setelah dibuka; mayones dan dressing krim
masuk kulkas dan habiskan dalam 10 hari; bumbu basah 14 hari; bumbu instant kering
hingga 6 bulan. Detailnya di [Panduan Menyimpan Produk](/pages/panduan-simpan).

### Apakah semua produk berlabel tanggal kedaluwarsa?
Ya. Setiap botol, pouch, dan sachet punya tanggal produksi serta kedaluwarsa yang
tercetak jelas — termasuk tanggal pembukaan yang sebaiknya Anda tulis sendiri.

### Kalau pesan bumbu masak instant, perlu bumbu lain lagi?
Tidak untuk masakan dasar — tinggal tambah garam, gula, dan air sesuai selera.
Bumbu instant berfungsi menggantikan menumis bumbu ulek dari nol di dapur.

## Retur & Voucher

### Bisa retur atau tukar kemasan?
Bisa, selama 7 hari sejak paket diterima dengan syarat kemasan masih segel utuh.
Baca [Kebijakan Retur](/pages/kebijakan-retur) untuk detail.

### Cara pakai voucher?
Masukkan kode voucher di halaman keranjang, lalu klik **Gunakan**. Diskon otomatis
terhitung sebelum pembayaran. Satu voucher berlaku satu kali per akun.

### Gratis ongkir ada?
Ada. Gunakan kode **ONGKIRGRATIS** untuk belanja minimal Rp150.000 — ongkos kirim
otomatis Rp0.
MD,
            ],
            [
                'slug' => 'kontak',
                'title' => 'Hubungi Kami',
                'body' => <<<'MD'
# Hubungi Kami

Kami senang mendengar dari Anda. Tim Cap Bunga Matahari siap membantu memilihkan
produk dapur yang pas untuk kebutuhan Anda.

## Alamat Toko

**Cap Bunga Matahari**
Jl. Contoh Alamat No. 123, RT 01/RW 02
Menteng, Jakarta Pusat, DKI Jakarta 10310

## Jam Operasional

| Hari | Jam |
|---|---|
| Senin - Jumat | 09.00 - 17.00 WIB |
| Sabtu | 09.00 - 15.00 WIB |
| Minggu & Hari Libur Nasional | Tutup (chat WhatsApp tetap kami balas) |

## Cara Menghubungi

- **WhatsApp** 0851-7305-6635 — balasan tercepat pada jam operasional.
- **Email** cv.candrafoodofficial@gmail.com — untuk kerja sama, reseller, atau keluhan detail.
- **Instagram** @contohtoko — intip tips masak dan promo bulanan.

## Kerja Sama & Reseller

Tertarik menjadi reseller atau memesan untuk katering? Kirim email ke
cv.candrafoodofficial@gmail.com dengan subjek **[Kerja Sama]** dan ceritakan kebutuhan
Anda. Tim kami akan menghubungi Anda dalam 2 hari kerja.
MD,
            ],
        ];

        foreach ($pages as $p) {
            Page::updateOrCreate(
                ['slug' => $p['slug']],
                ['title' => $p['title'], 'body' => $p['body'], 'updated_by' => $authorId]
            );
        }
    }
}
