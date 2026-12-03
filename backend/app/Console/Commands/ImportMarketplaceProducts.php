<?php

namespace App\Console\Commands;

use App\Services\MarketplaceProductImporter;
use Illuminate\Console\Command;

/**
 * Impor katalog dari export marketplace (lihat MarketplaceProductImporter).
 *
 *   php artisan marketplace:import /path/ke/folder-export
 *   php artisan marketplace:import /path/ke/folder-export --dry-run
 *
 * Impor MENGGANTIKAN seluruh katalog produk (varian & gambar). Riwayat pesanan,
 * pembayaran, dan pelanggan tidak disentuh.
 */
class ImportMarketplaceProducts extends Command
{
    protected $signature = 'marketplace:import
        {dir : Direktori berisi file export XLSX}
        {--dry-run : Baca & tampilkan ringkasan tanpa mengubah database}';

    protected $description = 'Ganti katalog produk dari export marketplace (produk, varian, berat & foto per varian)';

    public function handle(MarketplaceProductImporter $importer): int
    {
        $dir = rtrim((string) $this->argument('dir'), '/');

        if (! is_dir($dir)) {
            $this->error("Direktori tidak ditemukan: {$dir}");

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->dryRun($dir);

            return self::SUCCESS;
        }

        $this->info('Mengunduh gambar & mengganti katalog…');
        $started = microtime(true);

        $stats = $importer->import($dir);

        $elapsed = round(microtime(true) - $started, 1);

        $this->newLine();
        $this->info("Selesai dalam {$elapsed} detik.");
        $this->table(['Metrik', 'Jumlah'], [
            ['Produk diimpor', $stats['produk']],
            ['Varian diimpor', $stats['varian']],
            ['Galeri produk tersimpan', $stats['gambar']],
            ['Foto per varian tersimpan', $stats['gambar_varian']],
            ['Gambar gagal diunduh', $stats['gagal_gambar']],
        ]);

        if ($stats['gagal_gambar'] > 0) {
            $this->warn('Sebagian gambar gagal diunduh — jalankan ulang perintah untuk mengulang (cache URL dihindari).');
        }

        return self::SUCCESS;
    }

    /** Tampilkan apa yang akan diimpor tanpa menyentuh database. */
    protected function dryRun(string $dir): void
    {
        $this->info('DRY RUN — tidak ada perubahan database atau file.');
        $this->newLine();

        $files = collect(scandir($dir) ?? [])
            ->filter(fn ($f) => str_ends_with($f, '.xlsx'))
            ->values();

        $this->line('File ditemukan: '.$files->implode(', '));
        $this->newLine();

        $reflection = new \ReflectionClass(MarketplaceProductImporter::class);
        $collect = $reflection->getMethod('collect');
        $collect->setAccessible(true);

        $products = $collect->invoke(app(MarketplaceProductImporter::class), $dir);

        $variantCount = 0;
        $withVariantImage = 0;
        $imageUrls = [];
        $categories = [];

        foreach ($products as $p) {
            $variantCount += count($p['variants']);
            if ($p['option_images'] !== []) {
                $withVariantImage++;
            }
            foreach (array_merge([$p['cover']], $p['gallery'], array_values($p['option_images'])) as $u) {
                if ($u) {
                    $imageUrls[$u] = true;
                }
            }
            $categories[$p['source_category']] = ($categories[$p['source_category']] ?? 0) + 1;
        }

        $this->table(['Metrik', 'Jumlah'], [
            ['Produk', count($products)],
            ['Varian', $variantCount],
            ['Produk dgn foto per varian', $withVariantImage],
            ['URL gambar unik (diunduh)', count($imageUrls)],
        ]);

        $this->line('Kategori sumber:');
        arsort($categories);
        foreach ($categories as $cat => $n) {
            $this->line(sprintf('  %4d  %s', $n, $cat));
        }

        $this->newLine();
        $this->line('Contoh 3 produk pertama:');
        foreach (array_slice($products, 0, 3) as $p) {
            $first = $p['variants'][0] ?? null;
            $this->line(sprintf(
                '  • %s [kategori: %s]',
                mb_substr($p['name'], 0, 60),
                $p['source_category'] !== '' ? mb_substr($p['source_category'], 0, 55) : '-',
            ));
            $this->line(sprintf(
                '      galeri=%d gambar_opsi=%d varian=%d | varian[0] sku=%s harga=%s stok=%s',
                count($p['gallery']),
                count($p['option_images']),
                count($p['variants']),
                $first['sku'] ?? '-',
                $first['price'] ?? '-',
                $first['stock'] ?? '-',
            ));
        }
    }
}
