<?php

namespace App\Services;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\KoreksiKompen;
use App\Models\Mahasiswa;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Satu-satunya tempat menghitung jam wajib, jam terlaksana, sisa, dan status kompensasi.
 *
 * Aturan:
 * - Jam wajib = jumlah jam semua periode yang TIDAK dibatalkan (B08: sisa terbawa antar periode).
 * - Jam terlaksana = sesi berstatus selesai dan sudah divalidasi, tidak terhapus (soft delete).
 * - Sisa = wajib - terlaksana, tidak pernah negatif.
 */
class KompenHitung
{
    // Kode status yang dipakai di seluruh aplikasi
    public const BELUM_MULAI = 'belum_mulai';

    public const BERJALAN = 'berjalan';

    public const SELESAI = 'selesai';

    public const DIBATALKAN = 'dibatalkan';

    public const TIDAK_ADA = 'tidak_ada';

    // Teks untuk lencana di tampilan
    private const LABEL = [
        self::BELUM_MULAI => 'Belum Mulai',
        self::BERJALAN => 'Berjalan',
        self::SELESAI => 'Selesai',
        self::DIBATALKAN => 'Dibatalkan',
        self::TIDAK_ADA => 'Tidak ada kewajiban',
    ];

    /** Teks tampilan untuk satu kode status. */
    public static function label(string $status): string
    {
        return self::LABEL[$status] ?? $status;
    }

    /**
     * Menentukan status dari angka. Fungsi murni (tanpa database) agar mudah diuji.
     *
     * @param  int  $wajib  total jam wajib dari baris yang tidak dibatalkan
     * @param  int  $terlaksana  total jam terlaksana
     * @param  int  $barisAktif  jumlah baris jumlah_kompen yang tidak dibatalkan
     * @param  int  $barisDibatalkan  jumlah baris jumlah_kompen yang dibatalkan
     */
    public static function tentukanStatus(int $wajib, int $terlaksana, int $barisAktif, int $barisDibatalkan): string
    {
        // Tidak ada baris aktif: semuanya dibatalkan, atau memang belum pernah ada kewajiban
        if ($barisAktif === 0) {
            return $barisDibatalkan > 0 ? self::DIBATALKAN : self::TIDAK_ADA;
        }

        // Ada baris, tetapi jam wajibnya 0 (mis. setelah dikonfirmasi jadi 0) dan belum ada realisasi
        if ($wajib === 0 && $terlaksana === 0) {
            return self::TIDAK_ADA;
        }

        // Sisa tidak pernah negatif
        $sisa = max(0, $wajib - $terlaksana);

        if ($sisa === 0) {
            return self::SELESAI;
        }

        return $terlaksana === 0 ? self::BELUM_MULAI : self::BERJALAN;
    }

    /**
     * Batas bawah jam wajib untuk satu baris jumlah_kompen.
     * Syarat: total jam wajib (semua periode) tidak boleh lebih kecil dari jam terlaksana.
     * Contoh: wajib 16 + 16 = 32, terlaksana 20, baris ini 16 -> minimum 20 - (32 - 16) = 4.
     * Fungsi murni.
     */
    public static function hitungJamMinimum(int $terlaksana, int $wajibTotalAktif, int $jamBarisIni): int
    {
        return max(0, $terlaksana - ($wajibTotalAktif - $jamBarisIni));
    }

    /**
     * Ringkasan banyak mahasiswa sekaligus (dua query saja, tanpa N+1).
     * Hasil: array berkunci id mahasiswa, tiap isinya:
     *   wajib, wajib_periode, terlaksana, sisa, status, label
     *
     * @param  int[]  $mahasiswaIds
     * @param  int|null  $periodeId  bila diisi, wajib_periode = jam wajib pada periode itu saja
     */
    public static function ringkasanBanyak(array $mahasiswaIds, ?int $periodeId = null): array
    {
        $mahasiswaIds = array_values(array_unique(array_map('intval', $mahasiswaIds)));
        if (empty($mahasiswaIds)) {
            return [];
        }

        // Query 1: jam wajib dan jumlah baris per mahasiswa (baris dibatalkan dipisah)
        $wajib = JumlahKompen::whereIn('mahasiswa_id', $mahasiswaIds)
            ->selectRaw(
                'mahasiswa_id,
                 SUM(CASE WHEN dibatalkan_pada IS NULL THEN jumlah_jam ELSE 0 END) AS wajib,
                 SUM(CASE WHEN dibatalkan_pada IS NULL AND periode_id = ? THEN jumlah_jam ELSE 0 END) AS wajib_periode,
                 SUM(CASE WHEN dibatalkan_pada IS NULL THEN 1 ELSE 0 END) AS baris_aktif,
                 SUM(CASE WHEN dibatalkan_pada IS NOT NULL THEN 1 ELSE 0 END) AS baris_batal',
                [$periodeId ?? 0]
            )
            ->groupBy('mahasiswa_id')
            ->get()
            ->keyBy('mahasiswa_id');

        // Query 1b: koreksi/penyesuaian (boleh negatif), mis. PDF kumulatif lebih kecil dari sistem.
        $koreksi = KoreksiKompen::whereIn('mahasiswa_id', $mahasiswaIds)
            ->selectRaw('mahasiswa_id, SUM(jumlah_jam) AS koreksi')
            ->groupBy('mahasiswa_id')
            ->pluck('koreksi', 'mahasiswa_id');

        $koreksiPeriode = $periodeId === null
            ? collect()
            : KoreksiKompen::whereIn('mahasiswa_id', $mahasiswaIds)
                ->where('periode_id', $periodeId)
                ->selectRaw('mahasiswa_id, SUM(jumlah_jam) AS koreksi')
                ->groupBy('mahasiswa_id')
                ->pluck('koreksi', 'mahasiswa_id');

        // Query 2: jam terlaksana per mahasiswa (selesai + tervalidasi, soft delete otomatis dikecualikan).
        // Realisasi sebelum baris kewajiban diaktifkan kembali (mulai_dihitung_id) tidak dihitung.
        $terlaksana = Kompen::tervalidasi()
            ->join('jumlah_kompen', 'jumlah_kompen.id', '=', 'kompen.jumlah_kompen_id')
            ->whereIn('kompen.mahasiswa_id', $mahasiswaIds)
            ->where(fn ($q) => $q
                ->whereNull('jumlah_kompen.mulai_dihitung_id')
                ->orWhereColumn('kompen.id', '>', 'jumlah_kompen.mulai_dihitung_id'))
            ->selectRaw('kompen.mahasiswa_id, SUM(kompen.jumlah_jam_pelaksanaan) AS jam')
            ->groupBy('kompen.mahasiswa_id')
            ->pluck('jam', 'kompen.mahasiswa_id');

        // Susun hasil; mahasiswa tanpa data mendapat nilai 0 dan status "tidak ada"
        $hasil = [];
        foreach ($mahasiswaIds as $id) {
            $w = $wajib->get($id);

            $jamWajib = max(0, (int) ($w->wajib ?? 0) + (int) ($koreksi[$id] ?? 0));
            $jamPeriode = max(0, (int) ($w->wajib_periode ?? 0) + (int) ($koreksiPeriode[$id] ?? 0));
            $jamLaksana = (int) ($terlaksana[$id] ?? 0);
            $status = self::tentukanStatus(
                $jamWajib, $jamLaksana, (int) ($w->baris_aktif ?? 0), (int) ($w->baris_batal ?? 0)
            );

            $hasil[$id] = [
                'wajib' => $jamWajib,
                'wajib_periode' => $jamPeriode,
                'terlaksana' => $jamLaksana,
                'sisa' => max(0, $jamWajib - $jamLaksana),
                'status' => $status,
                'label' => self::label($status),
            ];
        }

        return $hasil;
    }

    /** Ringkasan satu mahasiswa (model atau id). */
    public static function ringkasan(Mahasiswa|int $mahasiswa, ?int $periodeId = null): array
    {
        $id = $mahasiswa instanceof Mahasiswa ? $mahasiswa->id : $mahasiswa;

        return self::ringkasanBanyak([$id], $periodeId)[$id];
    }

    /**
     * Jam terlaksana sampai tanggal tertentu (dipakai sebagai baseline PDF kumulatif).
     * Aturan sama dengan ringkasanBanyak: hanya realisasi tervalidasi dan menghormati
     * mulai_dihitung_id saat baris kewajiban diaktifkan kembali.
     *
     * @param  int[]  $mahasiswaIds
     * @return array<int,int> mahasiswa_id => jam
     */
    public static function terlaksanaSampai(array $mahasiswaIds, ?Carbon $tanggal): array
    {
        $mahasiswaIds = array_values(array_unique(array_map('intval', $mahasiswaIds)));
        if (empty($mahasiswaIds)) {
            return [];
        }

        $jam = Kompen::tervalidasi()
            ->join('jumlah_kompen', 'jumlah_kompen.id', '=', 'kompen.jumlah_kompen_id')
            ->whereIn('kompen.mahasiswa_id', $mahasiswaIds)
            ->when($tanggal, fn ($q) => $q->where('kompen.divalidasi_pada', '<=', $tanggal->copy()->endOfDay()))
            ->where(fn ($q) => $q
                ->whereNull('jumlah_kompen.mulai_dihitung_id')
                ->orWhereColumn('kompen.id', '>', 'jumlah_kompen.mulai_dihitung_id'))
            ->selectRaw('kompen.mahasiswa_id, SUM(kompen.jumlah_jam_pelaksanaan) AS jam')
            ->groupBy('kompen.mahasiswa_id')
            ->pluck('jam', 'kompen.mahasiswa_id')
            ->map(fn ($nilai) => (int) $nilai)
            ->all();

        // Semua mahasiswa harus punya nilai. 0 berarti tidak ada realisasi yang masuk hitungan;
        // tanpa ini pemanggil bisa keliru memakai total realisasi saat ini sebagai baseline PDF.
        return array_replace(array_fill_keys($mahasiswaIds, 0), $jam);
    }

    /**
     * Jam terlaksana per baris kewajiban, satu query.
     * Menghormati mulai_dihitung_id: realisasi sebelum baris diaktifkan kembali tidak ikut.
     *
     * @param  int[]  $mahasiswaIds
     * @return Collection<int, int> jumlah_kompen_id => jam
     */
    public static function terlaksanaPerKewajiban(array $mahasiswaIds)
    {
        $mahasiswaIds = array_values(array_unique(array_map('intval', $mahasiswaIds)));
        if (empty($mahasiswaIds)) {
            return collect();
        }

        return Kompen::tervalidasi()
            ->join('jumlah_kompen', 'jumlah_kompen.id', '=', 'kompen.jumlah_kompen_id')
            ->whereIn('kompen.mahasiswa_id', $mahasiswaIds)
            ->where(fn ($q) => $q
                ->whereNull('jumlah_kompen.mulai_dihitung_id')
                ->orWhereColumn('kompen.id', '>', 'jumlah_kompen.mulai_dihitung_id'))
            ->selectRaw('kompen.jumlah_kompen_id, SUM(kompen.jumlah_jam_pelaksanaan) AS jam')
            ->groupBy('kompen.jumlah_kompen_id')
            ->pluck('jam', 'kompen.jumlah_kompen_id')
            ->map(fn ($jam) => (int) $jam);
    }

    /**
     * Batas bawah jam wajib untuk satu baris jumlah_kompen milik mahasiswa.
     * Dipakai import (B06), ubah jam, dan konfirmasi "jadi 0".
     * Baris yang sudah dibatalkan tidak ikut dalam total wajib, jadi jamnya dihitung 0.
     */
    public static function jamMinimum(int $mahasiswaId, JumlahKompen $baris): int
    {
        $r = self::ringkasan($mahasiswaId);

        // Jam baris ini ikut dalam total wajib hanya bila barisnya belum dibatalkan
        $jamBarisIni = $baris->dibatalkan_pada ? 0 : (int) $baris->jumlah_jam;

        return self::hitungJamMinimum($r['terlaksana'], $r['wajib'], $jamBarisIni);
    }
}
