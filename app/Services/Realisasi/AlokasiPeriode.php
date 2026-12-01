<?php

namespace App\Services\Realisasi;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\Mahasiswa;
use Illuminate\Validation\ValidationException;

/**
 * Membagi jam kredit realisasi ke periode yang masih punya sisa.
 *
 * Aturan (keputusan pemilik proyek, 0.3 butir 1):
 * - Sisa jam dibawa antar periode (B08), tetapi tiap baris kompen menempel ke satu periode.
 * - Jam kredit dialokasikan ke periode TERLAMA yang masih punya sisa, dipecah otomatis bila perlu.
 * - Baris yang dibatalkan dosen wali tidak pernah menerima alokasi.
 *
 * Contoh: wajib 10 jam (genap 2024/2025, terlaksana 4) dan 8 jam (ganjil 2025/2026, terlaksana 0).
 * Realisasi 9 jam -> 6 jam ke 2024/2025, 3 jam ke 2025/2026 (dua baris, satu kelompok).
 */
class AlokasiPeriode
{
    /**
     * @param  string|null  $abaikanKelompok  kelompok yang sedang diubah; jamnya tidak dihitung
     *                                        sebagai terlaksana agar alokasi baru tidak dobel
     * @return array<int, array{jumlah_kompen_id: int, jam: int}>
     *
     * @throws ValidationException bila jam melebihi total sisa kewajiban mahasiswa
     */
    public static function bagi(Mahasiswa $mahasiswa, int $jam, ?string $abaikanKelompok = null): array
    {
        $jam = (int) $jam;

        if ($jam < 1) {
            throw ValidationException::withMessages([
                'jam_kredit' => 'Jam kredit minimal 1 jam.',
            ]);
        }

        $baris = JumlahKompen::with('periode')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->whereNull('dibatalkan_pada')
            ->get()
            // Periode terlama dulu: tahun mulai, lalu ganjil sebelum genap
            ->sortBy(fn (JumlahKompen $b) => sprintf(
                '%04d-%d',
                (int) $b->periode->tahunMulai(),
                (int) $b->periode->getSemesterIndex()
            ))
            ->values();

        // Jam terlaksana per baris, kecuali kelompok yang sedang diubah.
        // Realisasi sebelum baris diaktifkan kembali (mulai_dihitung_id) tidak dihitung.
        $terlaksana = Kompen::tervalidasi()
            ->join('jumlah_kompen', 'jumlah_kompen.id', '=', 'kompen.jumlah_kompen_id')
            ->where('kompen.mahasiswa_id', $mahasiswa->id)
            ->when($abaikanKelompok, fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('kompen.kelompok_id')
                ->orWhere('kompen.kelompok_id', '!=', $abaikanKelompok)))
            ->where(fn ($q) => $q
                ->whereNull('jumlah_kompen.mulai_dihitung_id')
                ->orWhereColumn('kompen.id', '>', 'jumlah_kompen.mulai_dihitung_id'))
            ->selectRaw('kompen.jumlah_kompen_id, SUM(kompen.jumlah_jam_pelaksanaan) AS jam')
            ->groupBy('kompen.jumlah_kompen_id')
            ->pluck('jam', 'kompen.jumlah_kompen_id');

        // Hitung total sisa untuk pesan galat yang jujur
        $sisa = $baris->map(fn (JumlahKompen $b) => max(0,
            (int) $b->jumlah_jam - (int) ($terlaksana[$b->id] ?? 0)
        ));

        $totalSisa = (int) $sisa->sum();

        if ($jam > $totalSisa) {
            throw ValidationException::withMessages([
                'jam_kredit' => "Jam melebihi sisa kewajiban (sisa {$totalSisa} jam).",
            ]);
        }

        // Ambil dari periode terlama sampai jam habis
        $alokasi = [];
        $sisaJam = $jam;

        foreach ($baris as $i => $b) {
            if ($sisaJam <= 0) {
                break;
            }

            $ambil = min($sisaJam, (int) $sisa[$i]);
            if ($ambil <= 0) {
                continue;
            }

            $alokasi[] = ['jumlah_kompen_id' => (int) $b->id, 'jam' => $ambil];
            $sisaJam -= $ambil;
        }

        // Pengaman: perhitungan di atas sudah menjamin cukup, ini jaring bila data berubah di tengah
        if ($sisaJam > 0) {
            throw ValidationException::withMessages([
                'jam_kredit' => "Jam melebihi sisa kewajiban (sisa {$totalSisa} jam).",
            ]);
        }

        return $alokasi;
    }
}
