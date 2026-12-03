<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Samakan rasio semua gambar produk ke 3:4 TANPA memotong.
 *
 * Foto marketplace rasio 1:1, sedangkan kartu & galeri produk memakai
 * aspect-ratio 3/4 dengan object-cover — akibatnya sisi kiri-kanan produk
 * terpotong. Perintah ini menambah bar atas-bawah berupa GRADASI warna tepi
 * asli gambar, sehingga:
 *   - tidak ada produk yang terpotong (tanpa crop), dan
 *   - bar menyatu dengan latar (gradasi tepi-atas -> tepi-bawah), bukan
 *     warna datar yang meninggalkan batas tajam.
 *
 * Idempoten: gambar yang sudah ~3:4 dilewati. Aman dijalankan ulang.
 *
 *   php artisan products:normalize-images
 *   php artisan products:normalize-images --limit=10
 *   php artisan products:normalize-images --dry-run
 */
class NormalizeProductImages extends Command
{
    protected $signature = 'products:normalize-images
        {--limit= : Batasi jumlah gambar yang diproses (untuk uji coba)}
        {--dry-run : Hitung tanpa mengubah berkas}';

    protected $description = 'Samakan rasio gambar produk ke 3:4 tanpa crop (bar gradasi warna tepi)';

    /** Rasio target kartu/galeri produk (PRD §7.3). */
    protected const TARGET_RATIO = 0.75;

    /** Toleransi "sudah pas" agar idempoten. */
    protected const TOLERANCE = 0.02;

    /** Kualitas JPEG keluaran. */
    protected const QUALITY = 88;

    public function handle(): int
    {
        $root = Storage::disk('public')->path('products');

        if (! is_dir($root)) {
            $this->error("Folder gambar tidak ditemukan: {$root}");

            return self::FAILURE;
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        $limit = $this->option('limit');
        if ($limit !== null && (int) $limit > 0) {
            $files = array_slice($files, 0, (int) $limit);
        }

        $this->info(sprintf('%d gambar ditemukan di %s', count($files), $root));
        $this->newLine();

        $stats = ['dinormalisasi' => 0, 'dilewati' => 0, 'gagal' => 0];

        $bar = $this->output->createProgressBar(count($files));
        $bar->start();

        foreach ($files as $path) {
            try {
                $result = $this->normalize($path);
                $stats[$result]++;
            } catch (\Throwable $e) {
                $stats['gagal']++;
                if ($this->output->isVerbose()) {
                    $this->newLine();
                    $this->warn(basename($path).': '.$e->getMessage());
                }
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(['Metrik', 'Jumlah'], [
            ['Dinormalisasi ke 3:4', $stats['dinormalisasi']],
            ['Dilewati (sudah pas)', $stats['dilewati']],
            ['Gagal', $stats['gagal']],
        ]);

        return $stats['gagal'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Normalisasi satu berkas. Kembalikan 'dinormalisasi'|'dilewati'.
     */
    protected function normalize(string $path): string
    {
        [$width, $height] = @getimagesize($path) ?: [0, 0];

        if ($width <= 0 || $height <= 0) {
            throw new \RuntimeException('dimensi tidak terbaca');
        }

        // Sudah pas 3:4 -> tidak disentuh (idempoten).
        if (abs(($width / $height) - self::TARGET_RATIO) < self::TOLERANCE) {
            return 'dilewati';
        }

        if ($this->option('dry-run')) {
            return 'dinormalisasi';
        }

        $targetHeight = (int) ceil($width / self::TARGET_RATIO);
        $tmp = $path.'.tmp.jpg';

        // Tahap 1: terapkan orientasi EXIF & buat salinan JPEG bersih.
        $this->runConvert([
            'convert', $path, '-auto-orient', '-quality', '95', $tmp,
        ]);

        if (! is_file($tmp)) {
            throw new \RuntimeException('tahap 1 gagal');
        }

        // Warna tepi asli (strip 3px) -> gradiasi bar atas/bawah.
        $top = $this->edgeColor($path, 'North', $width);
        $bottom = $this->edgeColor($path, 'South', $width);

        // Tahap 2: canvas gradiasi selebar gambar, gambar di tengah (tanpa crop).
        // Ekstensi .jpg wajib: tanpa ekstensi yang dikenali ImageMagick tak bisa
        // menebak format output dan gagal dengan "no encode delegate".
        $staged = $path.'.new.jpg';

        $this->runConvert([
            'convert',
            '-size', "1x{$targetHeight}", "gradient:{$top}-{$bottom}",
            '-resize', "{$width}x{$targetHeight}!",
            '(', $tmp, ')',
            '-gravity', 'center', '-composite',
            '-quality', (string) self::QUALITY,
            $staged,
        ]);

        if (! is_file($staged)) {
            @unlink($tmp);

            throw new \RuntimeException('tahap 2 gagal');
        }

        @unlink($tmp);
        rename($staged, $path);

        return 'dinormalisasi';
    }

    /** Warna rerata satu strip tepi (atas/bawah) sebagai heksadesimal. */
    protected function edgeColor(string $path, string $gravity, int $width): string
    {
        $process = new Process([
            'convert', $path,
            '-gravity', $gravity,
            '-crop', "{$width}x3+0+0", '+repage',
            '-resize', '1x1!',
            '-depth', '8',
            'txt:-',
        ]);
        $process->run();

        if (! $process->isSuccessful()) {
            return '#FFFFFF';
        }

        // Baris terakhir: "#RRGGBB (r,g,b)" — ambil heksadesimalnya.
        $lines = array_values(array_filter(explode("\n", $process->getOutput())));
        $last = end($lines) ?? '';

        if (preg_match('/#[0-9A-Fa-f]{6}/', $last, $m)) {
            return $m[0];
        }

        return '#FFFFFF';
    }

    /** @param  list<string>  $command  */
    protected function runConvert(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(120);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'convert gagal');
        }
    }
}
