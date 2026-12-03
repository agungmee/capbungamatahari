<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\File;

/**
 * Pembuat file placeholder SVG (tulis-tangan, tanpa ekstensi GD).
 *
 * - Gambar produk: rasio 3:4 (600x800), rect pastel + siluet kemasan bumbu + nama + label sudut.
 * - Banner: hero 16:7 (1600x700) dan promo (1200x400) dengan gradasi, judul, dan CTA pill.
 */
trait GeneratesSvg
{
    /** Tulis SVG ke disk public (path relatif terhadap storage/app/public). */
    protected function writeSvg(string $relativePath, string $svg): void
    {
        $absolute = storage_path('app/public/' . $relativePath);
        File::ensureDirectoryExists(dirname($absolute));
        file_put_contents($absolute, $svg);
    }

    /**
     * SVG satu gambar produk (600x800).
     *
     * @param  string  $shape  botol|sachet|jar|pack|ulekan — menentukan siluet.
     */
    protected function productSvg(string $name, string $label, string $bg, string $accent, string $shape): string
    {
        $lines = $this->wrapTitle($name, 24);
        $l1 = $this->svgText($lines[0] ?? '');
        $l2 = isset($lines[1]) ? sprintf(
            "\n  <text x=\"300\" y=\"674\" text-anchor=\"middle\" font-family=\"Poppins, Nunito, 'Segoe UI', sans-serif\" font-size=\"28\" font-weight=\"500\" fill=\"#1E2A2B\" fill-opacity=\"0.85\">%s</text>",
            $this->svgText($lines[1])
        ) : '';
        $aria = $this->svgText($name . ' — tampilan ' . $label);
        $labelSvg = $this->svgText(mb_strtoupper($label, 'UTF-8'));
        $garment = $this->garmentShape($shape, $accent);
        $labelWidth = max(120, (int) mb_strlen($label, 'UTF-8') * 15 + 40);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="600" height="800" viewBox="0 0 600 800" role="img" aria-label="{$aria}">
  <rect width="600" height="800" fill="#F7F9FA"/>
  <rect x="24" y="24" width="552" height="752" rx="28" fill="{$bg}"/>
  <circle cx="110" cy="130" r="140" fill="#FFFFFF" fill-opacity="0.35"/>
  <circle cx="505" cy="665" r="155" fill="#FFFFFF" fill-opacity="0.25"/>
  <path d="M300 168 L300 208" stroke="#1E2A2B" stroke-opacity="0.25" stroke-width="6" stroke-linecap="round"/>
  <circle cx="300" cy="210" r="10" fill="#1E2A2B" fill-opacity="0.25"/>
  {$garment}
  <text x="300" y="632" text-anchor="middle" font-family="Poppins, Nunito, 'Segoe UI', sans-serif" font-size="30" font-weight="600" fill="#1E2A2B">{$l1}</text>{$l2}
  <rect x="40" y="44" width="{$labelWidth}" height="48" rx="24" fill="#1E2A2B" fill-opacity="0.72"/>
  <text x="{$this->centerX($labelWidth)}" y="76" text-anchor="middle" font-family="Poppins, Nunito, sans-serif" font-size="20" font-weight="600" fill="#FFFFFF">{$labelSvg}</text>
  <text x="560" y="752" text-anchor="end" font-family="Poppins, Nunito, sans-serif" font-size="16" fill="#6B7B7C">Cap Bunga Matahari</text>
</svg>
SVG;
    }

    /** Posisi teks tengah label sudut (rect x=40, tinggi 48). */
    private function centerX(int $width): int
    {
        return 40 + intdiv($width, 2);
    }

    /**
     * Banner SVG murni dekoratif (gradasi + lingkaran pastel).
     *
     * Tengah sengaja dikosongkan: judul, subjudul, dan CTA dirender frontend
     * sebagai HTML overlay di atas gambar, sehingga menaruh teks di sini hanya
     * menduplikasi dan menimpanya.
     */
    protected function bannerSvg(int $w, int $h, string $bg, string $accent): string
    {
        $circleX1 = $w - 120;
        $circleX2 = $w - 380;
        $circleY2 = $h - 40;
        $circleX3 = $w - 250;
        $circleY3 = intdiv($h, 2);
        $r1 = intdiv($h, 3);
        $r2 = intdiv($h, 4);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}" role="presentation" focusable="false">
  <defs>
    <linearGradient id="cbmBg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="{$bg}"/>
      <stop offset="1" stop-color="{$accent}"/>
    </linearGradient>
  </defs>
  <rect width="{$w}" height="{$h}" fill="url(#cbmBg)"/>
  <circle cx="{$circleX1}" cy="110" r="{$r1}" fill="#FFFFFF" fill-opacity="0.28"/>
  <circle cx="{$circleX2}" cy="{$circleY2}" r="{$r2}" fill="#FFFFFF" fill-opacity="0.18"/>
  <circle cx="{$circleX3}" cy="{$circleY3}" r="95" fill="#2E7D7A" fill-opacity="0.16"/>
</svg>
SVG;
    }

    /** Siluet kemasan bumbu sederhana di tengah kanvas produk. */
    private function garmentShape(string $shape, string $accent): string
    {
        $stroke = 'stroke="#1E2A2B" stroke-opacity="0.18" stroke-width="6" stroke-linejoin="round"';

        return match ($shape) {
            // Botol saus/bumbu cair: tutup + leher + badan.
            'botol' => "<path d=\"M275 232 h50 v52 q30 24 30 62 v190 q0 22 -22 22 h-66 q-22 0 -22 -22 v-190 q0 -38 30 -62 z\" fill=\"{$accent}\" {$stroke}/>"
                . "\n  <rect x=\"269\" y=\"214\" width=\"62\" height=\"30\" rx=\"10\" fill=\"#1E2A2B\" fill-opacity=\"0.16\"/>"
                . "\n  <rect x=\"256\" y=\"376\" width=\"88\" height=\"86\" rx=\"10\" fill=\"#1E2A2B\" fill-opacity=\"0.10\"/>",
            // Standing pouch / sachet: badan melebar ke bawah + segel atas.
            'sachet' => "<path d=\"M240 250 h120 l14 300 q-74 26 -148 0 z\" fill=\"{$accent}\" {$stroke}/>"
                . "\n  <rect x=\"240\" y=\"230\" width=\"120\" height=\"26\" rx=\"8\" fill=\"#1E2A2B\" fill-opacity=\"0.16\"/>"
                . "\n  <path d=\"M300 300 l0 40 M300 300 l-30 20 M300 300 l30 20\" stroke=\"#1E2A2B\" stroke-opacity=\"0.18\" stroke-width=\"5\" stroke-linecap=\"round\"/>",
            // Toples rempah: tutup lebar + badan bulat.
            'jar' => "<rect x=\"232\" y=\"300\" width=\"136\" height=\"240\" rx=\"28\" fill=\"{$accent}\" {$stroke}/>"
                . "\n  <rect x=\"248\" y=\"244\" width=\"104\" height=\"58\" rx=\"14\" fill=\"#1E2A2B\" fill-opacity=\"0.16\"/>"
                . "\n  <rect x=\"254\" y=\"366\" width=\"92\" height=\"76\" rx=\"12\" fill=\"#1E2A2B\" fill-opacity=\"0.10\"/>",
            // Kardus paket/hampers: badan + pita silang.
            'pack' => "<path d=\"M222 330 h156 v212 q0 20 -20 20 h-116 q-20 0 -20 -20 z\" fill=\"{$accent}\" {$stroke}/>"
                . "\n  <rect x=\"214\" y=\"296\" width=\"172\" height=\"46\" rx=\"10\" fill=\"{$accent}\" {$stroke}/>"
                . "\n  <path d=\"M300 342 v220 M222 420 h156\" stroke=\"#1E2A2B\" stroke-opacity=\"0.18\" stroke-width=\"6\"/>",
            // Ulekan & pestle: mangkuk + gagang.
            'ulekan' => "<path d=\"M228 372 h144 q-8 168 -72 168 t-72 -168 z\" fill=\"{$accent}\" {$stroke}/>"
                . "\n  <rect x=\"216\" y=\"344\" width=\"168\" height=\"34\" rx=\"17\" fill=\"#1E2A2B\" fill-opacity=\"0.16\"/>"
                . "\n  <path d=\"M340 344 l58 -96\" stroke=\"#1E2A2B\" stroke-opacity=\"0.22\" stroke-width=\"22\" stroke-linecap=\"round\"/>",
            default => "<path d=\"M240 250 h120 l14 300 q-74 26 -148 0 z\" fill=\"{$accent}\" {$stroke}/>"
                . "\n  <rect x=\"240\" y=\"230\" width=\"120\" height=\"26\" rx=\"8\" fill=\"#1E2A2B\" fill-opacity=\"0.16\"/>",
        };
    }

    /** Pecah judul menjadi maksimal 2 baris (dibatasi panjang karakter). */
    private function wrapTitle(string $title, int $maxLen): array
    {
        $words = preg_split('/\s+/', trim($title)) ?: ['Bumbu'];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if (mb_strlen($candidate, 'UTF-8') <= $maxLen) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        if (count($lines) > 2) {
            $lines = array_slice($lines, 0, 2);
            $lines[1] = mb_substr($lines[1], 0, $maxLen - 1, 'UTF-8') . '…';
        }

        return $lines;
    }

    /** Escape teks agar aman di dalam atribut/teks XML. */
    private function svgText(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
