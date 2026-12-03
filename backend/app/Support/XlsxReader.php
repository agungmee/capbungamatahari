<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Pembaca XLSX minimal tanpa dependency tambahan.
 *
 * File export marketplace gagal dibaca openpyxl (metadata view invalid), jadi
 * parse manual: sharedStrings.xml + sheet1.xml. Cukup untuk file datar berisi
 * tabel (tanpa formula/gambar).
 */
class XlsxReader
{
    /**
     * Baca sheet pertama menjadi matriks nilai (satu array per baris).
     *
     * @return list<list<string|null>>
     */
    public static function read(string $path, ?string $sheetFile = null): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Tidak bisa membuka {$path}");
        }

        $shared = self::sharedStrings($zip);
        $sheet = $sheetFile ?? self::firstSheet($zip);

        $reader = new XMLReader();
        if (! $reader->open('zip://'.$path.'#'.$sheet)) {
            $zip->close();
            throw new RuntimeException("Sheet {$sheet} tidak ditemukan di {$path}");
        }

        $rows = [];
        $current = [];
        $cellRef = null;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
                $current = [];
                continue;
            }

            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row') {
                if ($current !== []) {
                    $rows[] = $current;
                }
                $current = [];
                continue;
            }

            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'c') {
                continue;
            }

            $cellRef = $reader->getAttribute('r');
            $type = $reader->getAttribute('t');
            $value = null;

            if ($reader->isEmptyElement) {
                $current[self::column($cellRef)] = null;
                continue;
            }

            // Baca isi elemen <c> sebagai subtree agar menangkap <v> dan <is>.
            $node = $reader->expand();
            if ($node === null) {
                continue;
            }

            if ($type === 'inlineStr') {
                $value = $node->getElementsByTagName('t')->item(0)?->textContent;
            } else {
                $v = $node->getElementsByTagName('v')->item(0)?->textContent;
                if ($type === 's' && $v !== null) {
                    $value = $shared[(int) $v] ?? null;
                } elseif ($v !== null) {
                    $value = $v;
                }
            }

            $current[self::column($cellRef)] = $value;
        }

        $reader->close();
        $zip->close();

        // Rapikan: setiap baris selebar kolom maksimum.
        $width = 0;
        foreach ($rows as $r) {
            $width = max($width, count($r));
        }

        return array_map(fn (array $r) => array_pad($r, $width, null), $rows);
    }

    /** @return list<string> */
    protected static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $reader = new XMLReader();
        $reader->XML($xml);

        $strings = [];
        $parts = [];
        $inT = false;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $parts = [];
                continue;
            }
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't') {
                $inT = true;
                if ($reader->isEmptyElement) {
                    $parts[] = '';
                    $inT = false;
                }
                continue;
            }
            if ($reader->nodeType === XMLReader::TEXT && $inT) {
                $parts[] = $reader->value;
                continue;
            }
            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 't') {
                $inT = false;
                continue;
            }
            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'si') {
                $strings[] = implode('', $parts);
            }
        }

        $reader->close();

        return $strings;
    }

    /** Nama file sheet pertama pada workbook. */
    protected static function firstSheet(ZipArchive $zip): string
    {
        $xml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($xml === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $rels = simplexml_load_string($xml);
        if ($rels === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        foreach ($rels->Relationship as $rel) {
            $target = (string) $rel['Target'];
            if (str_contains($target, 'worksheets/')) {
                $target = ltrim($target, '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** "AB12" -> 27 (indeks kolom berbasis 0). */
    protected static function column(?string $ref): int
    {
        $letters = rtrim((string) $ref, '0123456789');
        $index = 0;

        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }
}
