<?php

/**
 * Membuat PDF sintetis untuk tes parser dan import.
 *
 * Semua nama, NIM, NIDN, dan DPA di sini FIKTIF. Jangan mengganti dengan data
 * mahasiswa/dosen asli: berkas ini ikut di-commit dan dibaca CI.
 *
 * Jalankan: php tests/Fixtures/buat-fixture.php
 */

const LEBAR_HURUF = 5.0;

/** Escape teks untuk string literal PDF. */
function esc(string $t): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $t);
}

/** Satu baris teks; $perHuruf memecah tiap karakter seperti format SIAKAD kedua. */
function teks(float $x, float $y, string $t, bool $perHuruf = false): string
{
    if (! $perHuruf) {
        return "BT /F1 9 Tf 1 0 0 1 {$x} {$y} Tm (" . esc($t) . ") Tj ET\n";
    }

    $out = '';
    foreach (preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) as $c) {
        $out .= "BT /F1 9 Tf 1 0 0 1 {$x} {$y} Tm (" . esc($c) . ") Tj ET\n";
        $x += LEBAR_HURUF;
    }

    return $out;
}

/** Nomor baris dan NIM; NIM selalu per digit agar lebar digit terukur. */
function baris(int $no, array $r, float $y, bool $perHuruf): string
{
    $out = teks(60, $y, (string) $no);
    $out .= teks(85, $y, $r['nim'], true);

    $out .= teks(160, $y, $r['nama'][0], $perHuruf);
    foreach (array_slice($r['nama'], 1) as $i => $lanjutan) {
        $out .= teks(160, $y - 12 * ($i + 1), $lanjutan, $perHuruf);
    }

    // Kolom S dan I tidak dipakai perhitungan; tanda "-" menjaga bentuk tabel.
    $out .= teks(380, $y, '-');
    $out .= teks(400, $y, '-');

    $angka = (string) (int) $r['a'];
    $out .= teks(420, $y, $angka, $perHuruf);
    $out .= teks(450, $y, $angka, $perHuruf);

    if ($r['sp'] !== null) {
        $out .= teks(480, $y, 'SP' . $r['sp'], $perHuruf);
    }

    return $out;
}

function judulTabel(float $y, bool $perHuruf, float $nhX): string
{
    return teks(60, $y, 'Nr', $perHuruf)
        . teks(85, $y, 'NIM', $perHuruf)
        . teks(160, $y, 'Nama', $perHuruf)
        . teks($nhX, $y, 'Nh', $perHuruf)
        . teks(380, $y, 'S', $perHuruf)
        . teks(400, $y, 'I', $perHuruf)
        . teks(420, $y, 'A', $perHuruf)
        . teks(450, $y, 'Total SIA', $perHuruf);
}

function identitas(array $b, bool $perHuruf): string
{
    $y = 720;

    if ($perHuruf) {
        // Nilai di baris terpisah agar tiap huruf tetap di kiri x=250
        // (batas kotak identitas pada parser).
        return teks(60, $y, 'Program Studi :', $perHuruf)
            . teks(60, $y - 12, $b['prodi'], $perHuruf)
            . teks(60, $y - 24, 'Semester : ' . $b['semester'], $perHuruf)
            . teks(60, $y - 36, 'Kelas : Kelas ' . $b['kelas'], $perHuruf)
            . teks(60, $y - 48, 'DPA :', $perHuruf)
            . teks(60, $y - 60, $b['dpa'], $perHuruf)
            . teks(60, $y - 72, 'NIDN/NIDK : ' . $b['nidn'], $perHuruf)
            . teks(60, $y - 84, 'Dicetak Oleh : ADMIN', $perHuruf);
    }

    return teks(60, $y, 'Program Studi : ' . $b['prodi'])
        . teks(60, $y - 12, 'Semester : ' . $b['semester'])
        . teks(60, $y - 24, 'Kelas : Kelas ' . $b['kelas'])
        . teks(60, $y - 36, 'DPA : ' . $b['dpa'])
        . teks(60, $y - 48, 'NIDN/NIDK : ' . $b['nidn'])
        . teks(60, $y - 60, 'Dicetak Oleh : ADMIN');
}

function kaki(string $url, string $tanggal): string
{
    return teks(60, 30, 'pada ' . $tanggal . ' WIB')
        . teks(60, 18, $url);
}

/** Pecah satu blok menjadi halaman; halaman lanjutan tanpa identitas/header. */
function halaman(array $b, bool $perHuruf, string $kaki): array
{
    $halaman = [];
    $isi = identitas($b, $perHuruf) . judulTabel(600, $perHuruf, $b['nh']);
    $y = 570;
    $no = 1;

    foreach ($b['baris'] as $r) {
        if ($y < 100) {
            $halaman[] = $isi . $kaki;
            $isi = '';
            $y = 760;
        }

        $isi .= baris($no, $r, $y, $perHuruf);
        $no++;
        $y -= 30;
    }

    $halaman[] = $isi . $kaki;

    return $halaman;
}

function pdf(array $halaman): string
{
    $objek = [];
    $objek[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objek[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

    $anak = [];
    foreach ($halaman as $i => $isi) {
        $noHalaman = 4 + $i * 2;
        $noIsi = 5 + $i * 2;
        $anak[] = "{$noHalaman} 0 R";
        $objek[$noHalaman] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
            . '/Resources << /Font << /F1 3 0 R >> >> /Contents ' . $noIsi . ' 0 R >>';
        $objek[$noIsi] = "<< /Length " . strlen($isi) . " >>\nstream\n{$isi}endstream";
    }
    $objek[2] = '<< /Type /Pages /Kids [' . implode(' ', $anak) . '] /Count ' . count($halaman) . ' >>';
    ksort($objek);

    $pdf = "%PDF-1.4\n";
    $offset = [];
    foreach ($objek as $n => $isi) {
        $offset[$n] = strlen($pdf);
        $pdf .= "{$n} 0 obj\n{$isi}\nendobj\n";
    }

    $xref = strlen($pdf);
    $jumlah = count($objek) + 1;
    $pdf .= "xref\n0 {$jumlah}\n0000000000 65535 f \n";
    for ($n = 1; $n < $jumlah; $n++) {
        $pdf .= sprintf("%010d 00000 n \n", $offset[$n]);
    }
    $pdf .= "trailer\n<< /Size {$jumlah} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

    return $pdf;
}

/** Baris mahasiswa; $alpa dan $sp hanya untuk nomor tertentu, sisanya 0. */
function daftarBaris(int $jumlah, string $awalanNim, array $alpa, array $sp, array $nama): array
{
    $baris = [];
    for ($i = 1; $i <= $jumlah; $i++) {
        $baris[] = [
            'nim'  => $awalanNim . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            'nama' => $nama[$i] ?? ['MAHASISWA TAMBAHAN'],
            'a'    => $alpa[$i] ?? 0,
            'sp'   => $sp[$i] ?? null,
        ];
    }

    return $baris;
}

$format1 = [
    [
        'prodi' => 'D4 - Rekayasa Perangkat Lunak', 'semester' => 4, 'kelas' => 'C',
        'dpa' => 'RINA KARTIKA, S.Kom., M.Kom.', 'nidn' => '0012345678', 'nh' => 200,
        'baris' => daftarBaris(23, '6399990',
            [1 => 5, 2 => 5, 3 => 22, 4 => 21, 5 => 30, 6 => 5, 7 => 5],
            [3 => 1, 4 => 1, 5 => 1],
            [1 => ['ALIF RAHMAN HAKIM'], 2 => ['BUNGA SALSABILA'],
             3 => ['FARHAN ADITYA', 'PRATAMA'], 4 => ['CAHAYA PUTRI'],
             5 => ['MUHAMMAD RIZKY', 'PRATAMA'], 6 => ['MUHAMAD ZAHRAN', 'ANUGRAH', 'PUTRA'],
             7 => ['DEWI LESTARI']]),
    ],
    [
        'prodi' => 'D4 - Rekayasa Perangkat Lunak', 'semester' => 6, 'kelas' => 'B',
        'dpa' => 'RINA KARTIKA, S.Kom., M.Kom.', 'nidn' => '0012345678', 'nh' => 200,
        'baris' => daftarBaris(31, '6399991',
            [1 => 5, 2 => 50, 3 => 51],
            [2 => 3, 3 => 3],
            [1 => ['EKO PRASETYO'], 2 => ['FITRI HANDAYANI'], 3 => ['GALIH PERMANA']]),
    ],
];

$format2 = [
    [
        'prodi' => 'D3 - Teknik Informatika', 'semester' => 3, 'kelas' => 'A',
        'dpa' => 'SARI WULANDARI, S.Si.', 'nidn' => '0012345601', 'nh' => 330,
        'baris' => daftarBaris(20, '6399992',
            [1 => 5, 2 => 7, 3 => 24, 4 => 2, 5 => 2, 6 => 37, 7 => 2],
            [3 => 1, 6 => 2],
            [1 => ['ANDI SAPUTRA'], 3 => ['ANDI SAPUTRA', 'WIJAYA'], 6 => ['BAYU PERMANA']]),
    ],
    [
        'prodi' => 'D3 - Teknik Informatika', 'semester' => 3, 'kelas' => 'B',
        'dpa' => 'MIFTA NURJANNAH, S.Pd.', 'nidn' => '0012345602', 'nh' => 330,
        'baris' => daftarBaris(22, '6399993',
            [1 => 8, 2 => 3], [],
            [1 => ['CITRA DEWI'], 2 => ['DEDI KURNIAWAN']]),
    ],
    [
        'prodi' => 'D3 - Teknik Informatika', 'semester' => 3, 'kelas' => 'C',
        'dpa' => 'AGUS SETIAWAN, M.Kom.', 'nidn' => '0012345603', 'nh' => 330,
        'baris' => daftarBaris(20, '6399994',
            [1 => 8, 2 => 2], [],
            [1 => ['ENDRA WIJAYA'], 2 => ['FANI RAHMAWATI']]),
    ],
];

$halaman1 = [];
foreach ($format1 as $b) {
    $halaman1 = array_merge($halaman1, halaman(
        $b,
        false,
        kaki('https://siakad.test/laporan?id_semester=20252&id_wali=0012345678', '17 April 2026 16:04:39')
    ));
}

$halaman2 = [];
foreach ($format2 as $b) {
    $halaman2 = array_merge($halaman2, halaman(
        $b,
        true,
        kaki('https://siakad.test/laporan?id_semester=20261', '12 November 2026 10:16:51')
    ));
}

file_put_contents(__DIR__ . '/sintetis-1.pdf', pdf($halaman1));
file_put_contents(__DIR__ . '/sintetis-2.pdf', pdf($halaman2));

echo 'Dibuat: sintetis-1.pdf (' . count($halaman1) . ' halaman), '
    . 'sintetis-2.pdf (' . count($halaman2) . ' halaman)' . PHP_EOL;
