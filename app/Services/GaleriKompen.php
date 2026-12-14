<?php

namespace App\Services;

use App\Models\Kompen;
use App\Models\KompenBukti;
use App\Models\Ruang;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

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
     * @param  int|null  $ruangId  saring satu ruang saja
     */
    public static function ambil(?int $batas = null, ?int $halaman = null, ?int $ruangId = null): LengthAwarePaginator
    {
        $perHalaman = $batas ?? self::PER_HALAMAN;
        $halaman = $batas !== null ? 1 : max(1, (int) ($halaman ?? LengthAwarePaginator::resolveCurrentPage()));

        // Satu baris ringkas per pencatatan: total jam dan tanggal sesi terakhir.
        // Baris di-soft-delete otomatis dikecualikan oleh scope tervalidasi().
        $kelompok = Kompen::tervalidasi()
            ->whereNotNull('kelompok_id')
            ->whereHas('bukti')
            ->when($ruangId, fn ($q) => $q->where('ruang_id', $ruangId))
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

    /**
     * Ringkasan galeri untuk hero: jumlah pencatatan, ruang, jam, dan foto.
     *
     * @param  int|null  $ruangId  saring satu ruang saja
     * @return array{dokumentasi:int, ruang:int, jam:int, foto:int}
     */
    public static function ringkasan(?int $ruangId = null): array
    {
        $kelompok = Kompen::tervalidasi()
            ->whereNotNull('kelompok_id')
            ->whereHas('bukti')
            ->when($ruangId, fn ($q) => $q->where('ruang_id', $ruangId));

        $baris = (clone $kelompok)
            ->selectRaw('COUNT(DISTINCT kelompok_id) AS dokumentasi, COUNT(DISTINCT ruang_id) AS ruang, COALESCE(SUM(jumlah_jam_pelaksanaan), 0) AS jam')
            ->first();

        return [
            'dokumentasi' => (int) ($baris->dokumentasi ?? 0),
            'ruang' => (int) ($baris->ruang ?? 0),
            'jam' => (int) round($baris->jam ?? 0),
            'foto' => (int) KompenBukti::query()
                ->whereIn('kelompok_id', (clone $kelompok)->select('kelompok_id'))
                ->count(),
        ];
    }

    /**
     * Ruang yang punya dokumentasi tervalidasi, untuk pilihan saringan.
     *
     * @return Collection<int, Ruang>
     */
    public static function ruang(): Collection
    {
        $ruang = Ruang::query()
            ->whereIn('id', Kompen::tervalidasi()
                ->whereNotNull('kelompok_id')
                ->whereHas('bukti')
                ->select('ruang_id'))
            ->orderBy('nama_ruang')
            ->get();

        if ($ruang->isEmpty()) {
            return $ruang;
        }

        // Jumlah dokumentasi per ruang, agar chip/dropdown tetap informatif.
        $jumlah = Kompen::tervalidasi()
            ->whereNotNull('kelompok_id')
            ->whereHas('bukti')
            ->whereIn('ruang_id', $ruang->pluck('id'))
            ->selectRaw('ruang_id, COUNT(DISTINCT kelompok_id) AS jumlah')
            ->groupBy('ruang_id')
            ->pluck('jumlah', 'ruang_id');

        return $ruang->each(fn (Ruang $r) => $r->setAttribute('jumlah', (int) ($jumlah[$r->id] ?? 0)));
    }
}
