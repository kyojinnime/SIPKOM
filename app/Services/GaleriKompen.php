<?php

namespace App\Services;

use App\Models\Kompen;
use App\Models\KompenBukti;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Sumber data Galeri Kompensasi.
 *
 * Foto galeri HANYA berasal dari bukti yang diunggah pengawas saat mencatat
 * realisasi (tabel kompen_bukti). Kolom kompen.dokumentasi tidak dipakai lagi
 * karena isinya hanya foto contoh dari seeder, bukan hasil kerja mahasiswa.
 *
 * Satu kartu = satu pencatatan (satu kelompok_id), berisi 2-4 foto. Pencatatan
 * yang jamnya dipecah lintas periode tetap satu kartu karena berbagi kelompok_id.
 * Hanya pencatatan selesai + tervalidasi yang tampil, dan nama mahasiswa tidak
 * pernah ditampilkan (aturan B32).
 */
class GaleriKompen
{
    /** Jumlah kartu per halaman pada halaman galeri lengkap. */
    public const PER_HALAMAN = 12;

    /**
     * Kartu galeri, terbaru lebih dulu.
     *
     * @param  int|null  $batas  jumlah kartu tanpa halaman (untuk cuplikan Beranda)
     */
    public static function ambil(?int $batas = null, ?int $halaman = null): LengthAwarePaginator
    {
        $perHalaman = $batas ?? self::PER_HALAMAN;
        $halaman = $batas !== null ? 1 : max(1, (int) ($halaman ?? LengthAwarePaginator::resolveCurrentPage()));

        // Satu baris ringkas per pencatatan: total jam dan tanggal sesi terakhir.
        // Baris di-soft-delete otomatis dikecualikan oleh scope tervalidasi().
        $kelompok = Kompen::tervalidasi()
            ->whereNotNull('kelompok_id')
            ->whereHas('bukti')
            ->selectRaw('kelompok_id, MIN(id) AS baris_id, MAX(tgl_kompen) AS tanggal, SUM(jumlah_jam_pelaksanaan) AS jam')
            ->groupBy('kelompok_id')
            ->orderByDesc('tanggal')
            ->orderByDesc('baris_id');

        $paginator = $kelompok->paginate($perHalaman, ['*'], 'page', $halaman)->withQueryString();

        if ($paginator->isEmpty()) {
            return $paginator;
        }

        // Data tampilan dari satu baris wakil tiap kelompok (satu query, tanpa N+1)
        $wakil = Kompen::with('ruang')
            ->whereIn('id', $paginator->pluck('baris_id')->all())
            ->get()
            ->keyBy('id');

        // Semua foto tiap kelompok (satu query)
        $foto = KompenBukti::whereIn('kelompok_id', $paginator->pluck('kelompok_id')->all())
            ->orderBy('id')
            ->get()
            ->groupBy('kelompok_id');

        return $paginator->through(function ($baris) use ($wakil, $foto) {
            $k = $wakil->get($baris->baris_id);

            return [
                'ruang' => $k?->ruang?->nama_ruang ?? '-',
                'kegiatan' => $k?->kegiatan,
                'tanggal' => $k?->tgl_kompen?->locale('id')->translatedFormat('j F Y'),
                'jam' => (int) $baris->jam,
                'foto' => ($foto->get($baris->kelompok_id) ?? collect())
                    ->map(fn (KompenBukti $b) => route('galeri.bukti', $b->id))
                    ->values()
                    ->all(),
            ];
        });
    }
}
