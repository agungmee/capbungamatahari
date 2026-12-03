<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Database\Seeders\Concerns\GeneratesSvg;
use Illuminate\Database\Seeder;

/**
 * 30 produk bahan dapur sesuai 4 kategori toko:
 * Saus & Dressing (9), Minyak (8), Cuka (5), Bumbu Masak Instant (8)
 * + varian bentuk x kemasan + 5 gambar SVG per produk (rasio 3:4).
 *
 * Bentuk = Cair | Kental | Basah | Bubuk; kemasan = ml/gr dari set yang
 * dipakai filter storefront. Sebagian produk punya sale aktif/mendatang;
 * sebagian varian stok habis (0) atau menipis (1-5) agar realistis.
 */
class ProductSeeder extends Seeder
{
    use GeneratesSvg;

    /** @var array<string, array{0:string,1:string}> nama bentuk => [hex, kode SKU] */
    private const FORMS = [
        'Cair' => ['#E8C46A', 'CR'],
        'Kental' => ['#F0DFB8', 'KTL'],
        'Basah' => ['#D96A4F', 'BSH'],
        'Bubuk' => ['#EFD9A6', 'BUB'],
    ];

    /** Kemasan cair: tutup rapat, hindari panas langsung (minyak & cuka tahan lama). */
    private const CARE_CAIR = 'Tutup rapat setelah dibuka, simpan di tempat kering jauh dari kompor. Minyak dan cuka tahan lama — ikuti tanggal kedaluwarsa pada label.';

    /** Kemasan kering/sachet: jaga kelembapan agar tidak menggumpal. */
    private const CARE_KEMASAN = 'Simpan di tempat kering dan sejuk, jauhkan dari sinar matahari. Tutup rapat dengan klip setelah sachet dibuka supaya tidak lembap.';

    /** Bumbu basah siap pakai: wajib kulkas setelah segel dibuka. */
    private const CARE_BASAH = 'Simpan di kulkas setelah kemasan dibuka dan habiskan dalam 14 hari. Jangan mengambil dengan sendok basah.';

    public function run(): void
    {
        $products = $this->catalog();

        foreach ($products as $def) {
            $category = Category::where('slug', $def['category'])->firstOrFail();
            $basePrice = $def['price'];

            $product = Product::updateOrCreate(
                ['slug' => $def['slug']],
                [
                    'category_id' => $category->id,
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'material' => $def['material'],
                    'care_instructions' => $def['care'],
                    'gender' => 'unisex',
                    'age_min_months' => 0,
                    'age_max_months' => 144,
                    'tags' => $def['tags'],
                    'status' => $def['status'],
                    'weight_gram' => $def['weight'],
                    'meta' => [
                        'seo_title' => $def['name'] . ' | Cap Bunga Matahari',
                        'seo_description' => $def['seo'],
                    ],
                    'rating' => $def['rating'],
                    'review_count' => $def['reviews'],
                ]
            );

            $sale = $this->saleWindow($def['sale'] ?? null);

            // --- varian: kombinasi bentuk x kemasan, SKU CBM-{KODE}-{BENTUK}-{KEMASAN} ---
            foreach ($def['colors'] as $formName) {
                [$hex, $formCode] = self::FORMS[$formName];

                foreach ($def['sizes'] as $size) {
                    $weight = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $size));
                    $sku = sprintf('CBM-%s-%s-%s', $def['code'], $formCode, $weight);
                    $roll = crc32($sku) % 100;

                    // 6% habis, 10% menipis (1-5), sisanya stok normal
                    $stock = match (true) {
                        $roll < 6 => 0,
                        $roll < 16 => ($roll % 5) + 1,
                        default => 8 + ($roll % 33),
                    };

                    ProductVariant::updateOrCreate(
                        ['sku' => $sku],
                        [
                            'product_id' => $product->id,
                            'color' => $formName,
                            'color_hex' => $hex,
                            'size' => $size,
                            'price' => $basePrice,
                            'sale_price' => $sale ? $this->salePrice($basePrice) : null,
                            'sale_starts_at' => $sale['starts_at'] ?? null,
                            'sale_ends_at' => $sale['ends_at'] ?? null,
                            'stock' => $stock,
                            'reserved_stock' => 0,
                        ]
                    );
                }
            }

            // --- 5 gambar SVG per produk: Kemasan, Label, Tekstur, Penyajian, Varian ---
            $shape = $def['icon'];
            $bg = self::FORMS[$def['colors'][0]][0];
            $accent = '#FFFFFF';

            foreach (['Kemasan', 'Label', 'Tekstur', 'Penyajian', 'Varian'] as $i => $label) {
                $path = sprintf('products/%s-%d.svg', $def['slug'], $i + 1);
                $this->writeSvg($path, $this->productSvg($def['name'], $label, $bg, $accent, $shape));

                ProductImage::updateOrCreate(
                    ['product_id' => $product->id, 'path' => $path],
                    [
                        'variant_id' => null,
                        'alt' => sprintf('%s - tampilan %s', $def['name'], $label),
                        'sort_order' => $i,
                    ]
                );
            }
        }
    }

    /** Jendela sale: aktif (sudah lewat -> nanti) atau mendatang (mulai beberapa hari lagi). */
    private function saleWindow(?string $kind): ?array
    {
        return match ($kind) {
            'aktif' => ['starts_at' => now()->subDays(7), 'ends_at' => now()->addDays(14)],
            'nanti' => ['starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(24)],
            default => null,
        };
    }

    /** Harga sale dibulatkan ke ribuan, di bawah harga normal. */
    private function salePrice(int $price): int
    {
        return (int) (round($price * 0.8 / 1000) * 1000);
    }

    /**
     * Definisi katalog — 30 produk di 4 kategori:
     * Saus & Dressing 9, Minyak 8, Cuka 5, Bumbu Masak Instant 8.
     * Kemasan memakai satuan ml (cair) atau gr (kering) sesuai filter.
     *
     * @return list<array<string, mixed>>
     */
    private function catalog(): array
    {
        return [
            // ---------- Saus & Dressing ----------
            [
                'code' => 'STL1', 'slug' => 'saus-tomat-botol', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Saus Tomat Botol',
                'description' => 'Saus tomat klasik untuk nasi goreng, mie, dan sosis. Rasa tomatnya manis-asam seimbang, tidak terlalu encer sehingga menempel sempurna di wajan. Kemasan botol dengan tutup anti-tetes, sisa tinggal tutup dan simpan di kulkas.',
                'material' => 'Tomat, gula, cuka, garam, bumbu rempah',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 300, 'price' => 24000,
                'colors' => ['Kental'], 'sizes' => ['250 gr', '500 gr'],
                'tags' => ['saus', 'tomat', 'botol'],
                'seo' => 'Saus tomat botol manis-asam untuk nasi goreng dan mie. Kemasan 250 dan 500 gram.',
                'rating' => 4.7, 'reviews' => 132, 'status' => 'aktif', 'sale' => 'aktif',
            ],
            [
                'code' => 'STL2', 'slug' => 'saus-sambal-botol', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Saus Sambal Botol',
                'description' => 'Saus sambal botol dengan tingkat pedas sedang — pas untuk cocolan ayam goreng dan campuran mie goreng. Teksturnya halus, cabainya digiling halus bersama bawang sehingga tidak mengendap di dasar botol.',
                'material' => 'Cabai merah, bawang, gula, cuka, garam',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 300, 'price' => 22000,
                'colors' => ['Kental'], 'sizes' => ['250 gr', '500 gr'],
                'tags' => ['saus', 'sambal', 'pedas'],
                'seo' => 'Saus sambal botol pedas sedang untuk cocolan dan mie goreng. Kemasan 250 dan 500 gram.',
                'rating' => 4.6, 'reviews' => 118, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'STL3', 'slug' => 'saus-tiram', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Saus Tiram',
                'description' => 'Saus tiram untuk tumisan cah sawi, udang, dan mie goreng. Gurihnya datang dari tiram asli, bukan penyedap tunggal — satu sendok makan sudah mengubah tumisan biasa jadi istimewa.',
                'material' => 'Tiram, gula, garam, air, tepung',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 290, 'price' => 19000,
                'colors' => ['Kental'], 'sizes' => ['250 gr'],
                'tags' => ['saus', 'tiram', 'tumis'],
                'seo' => 'Saus tiram gurih untuk tumisan cah dan mie goreng. Kemasan 250 gram.',
                'rating' => 4.8, 'reviews' => 96, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'STL4', 'slug' => 'mayones-botol', 'category' => 'saus-dressing', 'icon' => 'jar',
                'name' => 'Mayones Botol',
                'description' => 'Mayones lembut untuk salad, sandwich, dan sosis gulung. Teksturnya kental tapi tidak amis, dibuat dari minyak nabati dan telur. Setelah dibuka simpan di kulkas dan habiskan dalam tiga minggu.',
                'material' => 'Minyak nabati, telur, cuka, garam, mustard',
                'care' => 'Setelah dibuka simpan di kulkas dan habiskan dalam 3 minggu. Gunakan sendok kering agar tidak mempercepat basi.',
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 540, 'price' => 33000,
                'colors' => ['Kental'], 'sizes' => ['500 gr'],
                'tags' => ['mayones', 'salad', 'sandwich'],
                'seo' => 'Mayones kental untuk salad dan sandwich, simpan di kulkas setelah dibuka. Kemasan 500 gram.',
                'rating' => 4.7, 'reviews' => 145, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'STL5', 'slug' => 'saus-barbeque', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Saus Barbeque',
                'description' => 'Saus barbeque manis-smoky untuk olesan ayam bakar dan sosis panggang. Ada sedikit rempah kayu manis di dalamnya yang keluar saat kena panas arang. Tinggal oles dua kali sambil dibakar.',
                'material' => 'Tomat, gula merah, cuka, bawang, rempah',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 290, 'price' => 26000,
                'colors' => ['Kental'], 'sizes' => ['250 ml'],
                'tags' => ['saus', 'barbeque', 'bakar'],
                'seo' => 'Saus barbeque manis-smoky untuk ayam bakar dan sosis panggang. Kemasan 250 ml.',
                'rating' => 4.5, 'reviews' => 77, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'STL6', 'slug' => 'saus-teriyaki', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Saus Teriyaki',
                'description' => 'Saus teriyaki manis-gurih khas Jepang untuk tumisan daging dan sayur. Kental karena direduksi dengan kecap asin dan gula, jadi tidak perlu ditambah kecap lagi saat memasak.',
                'material' => 'Kecap asin, gula, bawang putih, jahe, tepung',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 290, 'price' => 29000,
                'colors' => ['Kental'], 'sizes' => ['250 ml'],
                'tags' => ['saus', 'teriyaki', 'tumis'],
                'seo' => 'Saus teriyaki manis-gurih untuk tumisan daging dan sayur. Kemasan 250 ml.',
                'rating' => 4.6, 'reviews' => 84, 'status' => 'aktif', 'sale' => 'nanti',
            ],
            [
                'code' => 'STL7', 'slug' => 'sambal-bawang-botol', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Sambal Bawang Botol',
                'description' => 'Sambal bawang ulek dalam botol — cabai rawit dan bawang putih digiling kasar lalu disiram minyak panas, sama seperti buatan rumah. Pedasnya jujur, teksturnya masih bertumpuk. Simpan di kulkas setelah dibuka.',
                'material' => 'Cabai rawit, bawang putih, minyak, garam',
                'care' => self::CARE_BASAH,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 280, 'price' => 27000,
                'colors' => ['Basah'], 'sizes' => ['250 gr'],
                'tags' => ['sambal', 'bawang', 'pedas'],
                'seo' => 'Sambal bawang ulek kasar dalam botol, pedas jujur, simpan di kulkas. Kemasan 250 gram.',
                'rating' => 4.9, 'reviews' => 168, 'status' => 'aktif', 'sale' => 'aktif',
            ],
            [
                'code' => 'STL8', 'slug' => 'salad-dressing-caesar', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Salad Dressing Caesar',
                'description' => 'Dressing caesar krim untuk salad sayur dan roti panggang. Rasa keju parmesannya dominan tapi tidak menusuk, cocok untuk salad ala warung kopi. Kocok dulu sebelum dituang karena bahan alaminya mengendap.',
                'material' => 'Susu, keju, mustard, bawang putih, air jeruk',
                'care' => 'Kocok sebelum pakai. Setelah dibuka simpan di kulkas dan habiskan dalam 10 hari.',
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 540, 'price' => 35000,
                'colors' => ['Kental'], 'sizes' => ['500 ml'],
                'tags' => ['dressing', 'salad', 'caesar'],
                'seo' => 'Dressing caesar krim untuk salad dan roti panggang. Kemasan 500 ml.',
                'rating' => 4.4, 'reviews' => 61, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'STL9', 'slug' => 'kecap-manis', 'category' => 'saus-dressing', 'icon' => 'botol',
                'name' => 'Kecap Manis',
                'description' => 'Kecap manis kental dengan rasa kedelai yang roasty, bukan sekadar gula coklat. Untuk nasi goreng, sate, dan semur — tinggal tuang karena kekentalannya sudah pas. Tutup botolnya rapat supaya tidak mengundang lalat buah.',
                'material' => 'Kedelai, gula kelapa, garam, tepung terigu',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 300, 'price' => 17000,
                'colors' => ['Cair'], 'sizes' => ['250 ml', '500 ml'],
                'tags' => ['kecap', 'manis', 'nasi goreng'],
                'seo' => 'Kecap manis kental roasty untuk nasi goreng, sate, dan semur. Kemasan 250 dan 500 ml.',
                'rating' => 4.8, 'reviews' => 176, 'status' => 'aktif', 'sale' => null,
            ],

            // ---------- Minyak ----------
            [
                'code' => 'MNY1', 'slug' => 'minyak-goreng-1l', 'category' => 'minyak', 'icon' => 'sachet',
                'name' => 'Minyak Goreng Pouch 1 L',
                'description' => 'Minyak goreng kelapa sawit kemasan pouch satu liter — ukuran paling laku untuk dapur harian. Jernih, tidak berbau tengik, dan tidak mudah berbusa saat digoreng dua kali.',
                'material' => '100% minyak goreng kelapa sawit',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 1080, 'price' => 21000,
                'colors' => ['Cair'], 'sizes' => ['1 L'],
                'tags' => ['minyak', 'goreng', 'sawit'],
                'seo' => 'Minyak goreng kelapa sawit pouch 1 liter, jernih dan tidak mudah berbusa.',
                'rating' => 4.7, 'reviews' => 203, 'status' => 'aktif', 'sale' => 'aktif',
            ],
            [
                'code' => 'MNY2', 'slug' => 'minyak-goreng-2l', 'category' => 'minyak', 'icon' => 'sachet',
                'name' => 'Minyak Goreng Pouch 2 L',
                'description' => 'Kemasan dua liter untuk yang rutin menggoreng tiap hari — harganya lebih hemat per liternya. Pouch tebal berdiri sendiri di rak, ada pegangan untuk dituang tanpa tumpah.',
                'material' => '100% minyak goreng kelapa sawit',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 2100, 'price' => 40000,
                'colors' => ['Cair'], 'sizes' => ['2 L'],
                'tags' => ['minyak', 'goreng', 'hemat'],
                'seo' => 'Minyak goreng kelapa sawit pouch 2 liter, lebih hemat per liter. Berdiri sendiri di rak.',
                'rating' => 4.7, 'reviews' => 154, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'MNY3', 'slug' => 'minyak-goreng-5l', 'category' => 'minyak', 'icon' => 'botol',
                'name' => 'Minyak Goreng Jerigen 5 L',
                'description' => 'Kemasan jerigen lima liter untuk usaha kecil: warung gorengan, katering rumahan, dan penggorengan skala kecil. Tutup ulir rapat, ada pegangan tuang — sekali beli cukup untuk dua minggu operasional warung.',
                'material' => '100% minyak goreng kelapa sawit',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 5250, 'price' => 97000,
                'colors' => ['Cair'], 'sizes' => ['5 L'],
                'tags' => ['minyak', 'goreng', 'grosir'],
                'seo' => 'Minyak goreng jerigen 5 liter untuk warung dan katering, tutup ulir rapat.',
                'rating' => 4.8, 'reviews' => 92, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'MNY4', 'slug' => 'minyak-kelapa-murni', 'category' => 'minyak', 'icon' => 'botol',
                'name' => 'Minyak Kelapa Murni 500 ml',
                'description' => 'Minyak kelapa murni (VCO) dingin-diperas, aroma kelapanya masih kentara. Cocok untuk menumis sayur, menggoreng ayam kremes, dan campuran kopi susu. Harga memang di atas minyak sawit — ini karena prosesnya yang lambat.',
                'material' => '100% minyak kelapa murni',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 560, 'price' => 47000,
                'colors' => ['Cair'], 'sizes' => ['500 ml'],
                'tags' => ['minyak', 'kelapa', 'vco'],
                'seo' => 'Minyak kelapa murni (VCO) dingin-diperas untuk tumis dan kopi susu. Botol 500 ml.',
                'rating' => 4.9, 'reviews' => 71, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'MNY5', 'slug' => 'minyak-wijen', 'category' => 'minyak', 'icon' => 'botol',
                'name' => 'Minyak Wijen 250 ml',
                'description' => 'Minyak wijen panggang untuk memberi aroma kacang pada salad, ayam geprek, dan mi ayam. Cukup setengah sendok makan — terlalu banyak justru menutup rasa makanan utama. Kemasan botol kaca gelap supaya aromanya awet.',
                'material' => '100% minyak wijen panggang',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 280, 'price' => 34000,
                'colors' => ['Cair'], 'sizes' => ['250 ml'],
                'tags' => ['minyak', 'wijen', 'salad'],
                'seo' => 'Minyak wijen panggang untuk salad dan mi ayam, botol kaca gelap 250 ml.',
                'rating' => 4.8, 'reviews' => 66, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'MNY6', 'slug' => 'minyak-zaitun', 'category' => 'minyak', 'icon' => 'botol',
                'name' => 'Minyak Zaitun Extra Virgin 250 ml',
                'description' => 'Minyak zaitun extra virgin untuk dressing salad dan menumis sayur halus. Rasa fruity-nya jelas, tidak pahit — tanda cold-pressed yang benar. Jangan dipakai menggoreng mendidih, aromanya hilang.',
                'material' => '100% minyak zaitun extra virgin',
                'care' => 'Tutup rapat setelah dibuka; simpan jauh dari panas. Tidak untuk goreng mendidih — rasanya pahit bila terlalu panas.',
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 280, 'price' => 62000,
                'colors' => ['Cair'], 'sizes' => ['250 ml'],
                'tags' => ['minyak', 'zaitun', 'extra virgin'],
                'seo' => 'Minyak zaitun extra virgin untuk salad dan menumis, botol 250 ml. Jangan untuk goreng mendidih.',
                'rating' => 4.7, 'reviews' => 58, 'status' => 'aktif', 'sale' => 'nanti',
            ],
            [
                'code' => 'MNY7', 'slug' => 'minyak-kedelai', 'category' => 'minyak', 'icon' => 'sachet',
                'name' => 'Minyak Kedelai 1 L',
                'description' => 'Minyak kedelai untuk menggoreng tempe dan tahu sampai renyah — hasilnya lebih ringan dibanding minyak sawit. Warna minyaknya kuning bening dan tidak cepat menghitam saat dipakai berulang.',
                'material' => '100% minyak kedelai',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 1080, 'price' => 28000,
                'colors' => ['Cair'], 'sizes' => ['1 L'],
                'tags' => ['minyak', 'kedelai', 'goreng'],
                'seo' => 'Minyak kedelai 1 liter untuk goreng tempe dan tahu, kuning bening.',
                'rating' => 4.5, 'reviews' => 87, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'MNY8', 'slug' => 'minyak-goreng-kelapa', 'category' => 'minyak', 'icon' => 'sachet',
                'name' => 'Minyak Goreng Kelapa 1 L',
                'description' => 'Minyak kelapa hasil olahan kedua — lebih stabil digoreng daripada minyak sawit dan tidak mudah berasap. Aromanya ringan, tidak menutup rasa bumbu. Pilihan tepat untuk goreng pisang dan kremesan.',
                'material' => '100% minyak kelapa sawit olahan',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 1080, 'price' => 33000,
                'colors' => ['Cair'], 'sizes' => ['1 L'],
                'tags' => ['minyak', 'kelapa', 'goreng'],
                'seo' => 'Minyak goreng kelapa 1 liter, stabil untuk goreng pisang dan kremesan.',
                'rating' => 4.6, 'reviews' => 79, 'status' => 'aktif', 'sale' => null,
            ],

            // ---------- Cuka ----------
            [
                'code' => 'CKA1', 'slug' => 'cuka-apel', 'category' => 'cuka', 'icon' => 'botol',
                'name' => 'Cuka Apel 500 ml',
                'description' => 'Cuka apel fermentasi asli untuk salad dressing, acar, dan campuran minuman. Bening tanpa pewarna; endapan tipis di dasar botol itu normal — tanda tidak dipasteurisasi berlebihan. Asamnya lembut, tidak menyengat.',
                'material' => 'Sari apel fermentasi alami',
                'care' => 'Tutup rapat setelah dibuka; tahan lama di tempat kering. Endapan normal — kocok sebelum pakai.',
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 540, 'price' => 37000,
                'colors' => ['Cair'], 'sizes' => ['500 ml'],
                'tags' => ['cuka', 'apel', 'fermentasi'],
                'seo' => 'Cuka apel fermentasi asli untuk salad dan acar, botol 500 ml. Endapan normal.',
                'rating' => 4.8, 'reviews' => 112, 'status' => 'aktif', 'sale' => 'aktif',
            ],
            [
                'code' => 'CKA2', 'slug' => 'cuka-beras', 'category' => 'cuka', 'icon' => 'botol',
                'name' => 'Cuka Beras 500 ml',
                'description' => 'Cuka beras untuk masakan Asia: sushi rice, kimchi, dan acar sayur. Rasanya lebih halus dan sedikit manis dibanding cuka dapur — sayur tetap renyah setelah dikeringkan. Asamnya tidak menusuk hidung.',
                'material' => 'Cuka dari fermentasi beras',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 540, 'price' => 23000,
                'colors' => ['Cair'], 'sizes' => ['500 ml'],
                'tags' => ['cuka', 'beras', 'acar'],
                'seo' => 'Cuka beras halus untuk sushi rice, kimchi, dan acar. Botol 500 ml.',
                'rating' => 4.6, 'reviews' => 74, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'CKA3', 'slug' => 'cuka-putih-dapur', 'category' => 'cuka', 'icon' => 'botol',
                'name' => 'Cuka Putih Dapur 1 L',
                'description' => 'Cuka putih serbaguna untuk menyegarkan sayur, membersihkan buah, dan mengawetkan makanan. Rasanya tajam dan netral — tidak mengubah warna masakan. Kemasan satu liter untuk dapur yang rutin menggunakannya.',
                'material' => 'Cuka asam encer 5%',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 1080, 'price' => 16000,
                'colors' => ['Cair'], 'sizes' => ['1 L'],
                'tags' => ['cuka', 'dapur', 'serbaguna'],
                'seo' => 'Cuka putih dapur serbaguna untuk sayur dan mengawetkan makanan. Kemasan 1 liter.',
                'rating' => 4.5, 'reviews' => 98, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'CKA4', 'slug' => 'cuka-anggur-merah', 'category' => 'cuka', 'icon' => 'botol',
                'name' => 'Cuka Anggur Merah 250 ml',
                'description' => 'Cuka anggur merah untuk vinaigrette salad dan saus pasta. Warna merah gelapnya memberi tampilan cantik pada dressing, rasanya fruity dan tidak keras. Dipakai sedikit saja — satu sendok teh per porsi.',
                'material' => 'Cuka dari fermentasi anggur merah',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 280, 'price' => 44000,
                'colors' => ['Cair'], 'sizes' => ['250 ml'],
                'tags' => ['cuka', 'anggur', 'salad'],
                'seo' => 'Cuka anggur merah untuk vinaigrette dan saus pasta, botol 250 ml.',
                'rating' => 4.7, 'reviews' => 53, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'CKA5', 'slug' => 'cuka-kelapa', 'category' => 'cuka', 'icon' => 'botol',
                'name' => 'Cuka Kelapa 500 ml',
                'description' => 'Cuka kelapa tradisional dari nira yang difermentasi — asamnya bersih dan sedikit manis, khas untuk pindang dan sayur asem. Buatan pengrajin cuka di pesisir, bukan hasil fermentasi buatan pabrik.',
                'material' => 'Nira kelapa fermentasi alami',
                'care' => self::CARE_CAIR,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 540, 'price' => 29000,
                'colors' => ['Cair'], 'sizes' => ['500 ml'],
                'tags' => ['cuka', 'kelapa', 'tradisional'],
                'seo' => 'Cuka kelapa tradisional dari nira fermentasi untuk pindang dan sayur asem. Botol 500 ml.',
                'rating' => 4.6, 'reviews' => 41, 'status' => 'draft', 'sale' => null,
            ],

            // ---------- Bumbu Masak Instant ----------
            [
                'code' => 'INS1', 'slug' => 'bumbu-nasi-goreng-instan', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Nasi Goreng Instan',
                'description' => 'Satu sendok makan untuk satu porsi nasi goreng yang bumbunya merata, bukan garam dan kecap ditambah sendiri-sendiri. Aromanya keluar begitu kena wajan panas. Rasanya gurih sedang, cocok untuk seluruh keluarga.',
                'material' => 'Bawang merah, bawang putih, kecap manis bubuk, garam, merica, ebi',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 130, 'price' => 12000,
                'colors' => ['Bubuk'], 'sizes' => ['100 gr', '250 gr'],
                'tags' => ['nasi goreng', 'instant', 'praktis'],
                'seo' => 'Bumbu nasi goreng instan tinggal tuang, satu sendok satu porsi. Kemasan 100 dan 250 gram.',
                'rating' => 4.7, 'reviews' => 180, 'status' => 'aktif', 'sale' => 'aktif',
            ],
            [
                'code' => 'INS2', 'slug' => 'bumbu-soto-ayam', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Soto Ayam',
                'description' => 'Bumbu soto dengan kunyit dan ketumbar yang ditumis dulu sebelum dikeringkan, jadi kaldunya tetap harum seperti buatan sendiri. Seduh bersama air mendidih, tambahkan ayam suwir dan tauge, selesai. Cukup untuk satu liter kuah.',
                'material' => 'Kunyit, ketumbar, bawang, lengkuas, daun bawang, garam',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 130, 'price' => 13000,
                'colors' => ['Bubuk'], 'sizes' => ['100 gr', '250 gr'],
                'tags' => ['soto', 'kuah', 'instant'],
                'seo' => 'Bumbu soto ayam bubuk, cukup untuk 1 liter kuah harum. Kemasan 100 dan 250 gram.',
                'rating' => 4.8, 'reviews' => 134, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'INS3', 'slug' => 'bumbu-rendang-instan', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Rendang Instan',
                'description' => 'Bumbu rendang bubuk dengan cabe dan santan bubuk di dalamnya — tidak perlu repot ulek cabe atau takar santan. Untuk satu kilogram daging, tuang bumbu bersama santan dan masak sampai mengering. Pedas sedang, gurih dari kemiri sangrai.',
                'material' => 'Cabai, kelapa sangrai, kemiri, ketumbar, lengkuas, garam, santan bubuk',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 140, 'price' => 16000,
                'colors' => ['Bubuk'], 'sizes' => ['100 gr', '250 gr'],
                'tags' => ['rendang', 'instant', 'pedas'],
                'seo' => 'Bumbu rendang instan bubuk dengan santan, cukup untuk 1 kg daging. Kemasan 100 dan 250 gram.',
                'rating' => 4.9, 'reviews' => 175, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'INS4', 'slug' => 'bumbu-gulai-instan', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Gulai Instan',
                'description' => 'Bumbu gulai dengan aroma daun jeruk dan serai yang masih terasa, untuk gulai nangka muda, hati, atau singkong. Kental, hangat, dan tidak eneg. Satu kemasan cukup untuk setengah kilogram bahan.',
                'material' => 'Cabai, kunyit, daun jeruk, serai, lengkuas, kemiri, garam',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 135, 'price' => 15000,
                'colors' => ['Bubuk'], 'sizes' => ['100 gr', '250 gr'],
                'tags' => ['gulai', 'instant', 'santan'],
                'seo' => 'Bumbu gulai instan bubuk dengan aroma daun jeruk dan serai. Kemasan 100 dan 250 gram.',
                'rating' => 4.5, 'reviews' => 67, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'INS5', 'slug' => 'bumbu-kari-ayam', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Kari Ayam',
                'description' => 'Bumbu kari ala kampung dengan jinten dan kayu manis yang dipanggang dulu sebelum digiling. Kuahnya mengental sendiri dari kacang mede bubuk di dalamnya. Cocok untuk kari ayam, telur, atau kentang.',
                'material' => 'Inti kari, jinten, kayu manis, kacang mede, santan bubuk',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 135, 'price' => 14000,
                'colors' => ['Bubuk'], 'sizes' => ['100 gr', '250 gr'],
                'tags' => ['kari', 'instant', 'kampung'],
                'seo' => 'Bumbu kari ayam kampung dengan jinten dan kayu manis panggang. Kemasan 100 dan 250 gram.',
                'rating' => 4.6, 'reviews' => 72, 'status' => 'draft', 'sale' => null,
            ],
            [
                'code' => 'INS6', 'slug' => 'bumbu-sate-madura', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Sate Madura',
                'description' => 'Bumbu sate kacang gaya Madura: kacang sangrai giling kasar dengan gula palem dan asam. Tinggal encerkan air panas, aduk, siram di atas sate ayam. Pedas-manisnya seimbang dan tidak lengket di mulut.',
                'material' => 'Kacang sangrai, gula palem, bawang, asam, cabai',
                'care' => self::CARE_KEMASAN,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 130, 'price' => 12000,
                'colors' => ['Bubuk'], 'sizes' => ['100 gr', '250 gr'],
                'tags' => ['sate', 'kacang', 'madura'],
                'seo' => 'Bumbu sate kacang Madura, tinggal encerkan air panas. Kemasan 100 dan 250 gram.',
                'rating' => 4.7, 'reviews' => 94, 'status' => 'aktif', 'sale' => 'nanti',
            ],
            [
                'code' => 'INS7', 'slug' => 'bumbu-ungkep-ayam', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Ungkep Ayam',
                'description' => 'Bumbu ungkep basah lengkap: kunyit, lengkuas, daun salam, dan serai dalam satu kemasan. Ayam jadi kuning keemasan dan awet seharian — pas disimpan untuk sahur atau bekal. Rebus ayam dengan bumbu ini 25 menit, selesai.',
                'material' => 'Kunyit, lengkuas, serai, daun salam, bawang putih, garam',
                'care' => self::CARE_BASAH,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 310, 'price' => 21000,
                'colors' => ['Basah'], 'sizes' => ['250 gr', '500 gr'],
                'tags' => ['ungkep', 'ayam goreng', 'praktis'],
                'seo' => 'Bumbu ungkep ayam basah dengan kunyit dan daun salam, ayam kuning dalam 25 menit. Kemasan 250 dan 500 gram.',
                'rating' => 4.6, 'reviews' => 112, 'status' => 'aktif', 'sale' => null,
            ],
            [
                'code' => 'INS8', 'slug' => 'bumbu-marinasi-ayam-bakar', 'category' => 'bumbu-masak-instant', 'icon' => 'sachet',
                'name' => 'Bumbu Marinasi Ayam Bakar',
                'description' => 'Rendaman ayam bakar dengan kecap manis, bawang, dan rempah yang meresap sampai tulang. Rendam 30 menit, bakar di teflon atau arang, jadi. Kemasan pouch berdiri dengan tutup zip — sisa tinggal simpan di kulkas.',
                'material' => 'Kecap manis, bawang putih, ketumbar, lengkuas, jahe, air asam',
                'care' => self::CARE_BASAH,
                'gender' => 'unisex', 'age' => [0, 144], 'weight' => 310, 'price' => 23000,
                'colors' => ['Basah'], 'sizes' => ['250 gr', '500 gr'],
                'tags' => ['marinasi', 'ayam bakar', 'kecap'],
                'seo' => 'Bumbu marinasi ayam bakar basah kecap manis, rendam 30 menit langsung bakar. Kemasan 250 dan 500 gram.',
                'rating' => 4.9, 'reviews' => 167, 'status' => 'aktif', 'sale' => 'aktif',
            ],
        ];
    }
}
