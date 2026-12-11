<?php

namespace App\Services;

/**
 * Pilihan jumlah baris per halaman untuk semua daftar kompensasi.
 * Satu sumber agar Data Kompensasi publik, dosen wali/admin, dan Pemantauan
 * menawarkan pilihan yang sama.
 */
class UkuranHalaman
{
    /** Pilihan yang boleh dipakai lewat alamat ?per_page=. Berhenti di 100:
     *  lebih dari itu berat dirender di HP dan jarang dipakai orang. */
    public const PILIHAN = [20, 50, 100];

    public const BAWAAN = 20;

    /** Ukuran halaman dari nilai alamat; nilai asing atau array jatuh ke bawaan. */
    public static function dari(mixed $nilai): int
    {
        $angka = is_scalar($nilai) ? (int) $nilai : 0;

        return in_array($angka, self::PILIHAN, true) ? $angka : self::BAWAAN;
    }
}
