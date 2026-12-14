<?php

namespace App\Services;

use App\Models\DosenWali;
use App\Models\Kompen;
use App\Models\KompenSnapshot;
use App\Models\Mahasiswa;
use App\Models\PenugasanDosenWali;
use App\Models\Periode;

/**
 * Menyusun isi FORM PELAKSANAAN KOMPENSASI MAHASISWA (PDF).
 *
 * Sumber data:
 * - identitas: tabel mahasiswa, kelas, prodi
 * - semester dan tingkat: periode aktif + angkatan kelas
 * - dosen wali: penugasan kelas pada periode aktif (bila ada)
 * - pengawas lapangan: pengawas ruang tempat realisasi tervalidasi
 * - tabel pelaksanaan: baris kompen yang selesai dan sudah divalidasi
 * - sisa jam berjalan: jam wajib total dikurangi jam tiap pelaksanaan
 */
class FormKompensasiData
{
    /** Jumlah baris kosong minimal pada tabel pelaksanaan (mengikuti form resmi). */
    private const MIN_BARIS = 12;

    /**
     * @return array{
     *   mahasiswa: Mahasiswa, ring: array, semester: string, tingkat: string,
     *   jumlah_jam: int, prodi: string, dosen_wali: string, dosen_wali_nip: ?string,
     *   pengawas: string, baris: array, total_baris: int
     * }
     */
    public function ambil(Mahasiswa $mahasiswa): array
    {
        $mahasiswa->loadMissing('kelas.prodi');

        $ring = KompenHitung::ringkasan($mahasiswa);
        $periode = Periode::yangAktif();

        $semester = null;
        $tingkat = null;
        $labelSemester = '-';

        if ($periode && $mahasiswa->kelas) {
            $semester = SemesterHelper::hitungTampil((int) $mahasiswa->kelas->angkatan, $periode);
            $tingkat = (string) (int) ceil($semester / 2);
            $labelSemester = ucfirst($periode->semester).' '.$periode->tahun_ajaran;
        }

        $snapshot = KompenSnapshot::terakhir($mahasiswa->id);
        $pakaiSnapshot = $snapshot !== null && $snapshot->dicetak_pada !== null;
        $jumlahJam = $pakaiSnapshot ? (int) $snapshot->pdf_total : (int) $ring['wajib'];
        $baris = $this->barisPelaksanaan($mahasiswa, $jumlahJam, $pakaiSnapshot ? $snapshot : null);
        $dosen = $this->dosenWali($mahasiswa, $periode);

        return [
            'mahasiswa' => $mahasiswa,
            'ring' => $ring,
            'semester' => $labelSemester,
            'tingkat' => $tingkat ?? '-',
            'jumlah_jam' => $jumlahJam,
            'prodi' => $mahasiswa->kelas?->prodi?->nama_prodi ?? '-',
            'dosen_wali' => $dosen?->nama_dosen ?? '-',
            'dosen_wali_nip' => $dosen?->nip,
            'pengawas' => $this->namaPengawas($mahasiswa),
            'baris' => $baris,
            'total_baris' => count($baris),
        ];
    }

    /**
     * Baris tabel pelaksanaan, ditambah baris kosong sampai MIN_BARIS.
     * Sisa jam dihitung berjalan: jam wajib total dikurangi tiap pelaksanaan.
     */
    private function barisPelaksanaan(Mahasiswa $mahasiswa, int $jamWajib, ?KompenSnapshot $snapshot = null): array
    {
        $realisasi = Kompen::tervalidasi()
            ->with('ruang.pengawas')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->when($snapshot?->dicetak_pada, fn ($q) => $q
                ->where('divalidasi_pada', '>', $snapshot->dicetak_pada->copy()->endOfDay()))
            ->orderBy('tgl_kompen')->orderBy('id')
            ->get();

        $sisa = $jamWajib;
        $baris = [];

        foreach ($realisasi as $k) {
            $jam = (int) $k->jumlah_jam_pelaksanaan;
            $sisa = max(0, $sisa - $jam);

            $baris[] = [
                'tanggal' => $k->tgl_kompen?->locale('id')->translatedFormat('l, d/m/Y') ?? '-',
                'tempat' => $k->ruang?->nama_ruang ?? '-',
                'jam' => $jam,
                'sisa' => $sisa,
                'keterangan' => $k->kegiatan ?: '-',
            ];
        }

        while (count($baris) < self::MIN_BARIS) {
            $baris[] = ['tanggal' => '', 'tempat' => '', 'jam' => '', 'sisa' => '', 'keterangan' => ''];
        }

        return $baris;
    }

    /** Dosen wali pengampu kelas pada periode aktif, atau penugasan terakhir bila tidak ada. */
    private function dosenWali(Mahasiswa $mahasiswa, ?Periode $periode): ?DosenWali
    {
        if (! $mahasiswa->kelas_id) {
            return null;
        }

        $penugasan = PenugasanDosenWali::with('dosenWali')
            ->where('kelas_id', $mahasiswa->kelas_id)
            ->when($periode, fn ($q) => $q->where('periode_id', $periode->id))
            ->orderByDesc('id')
            ->first()
            ?? PenugasanDosenWali::with('dosenWali')
                ->where('kelas_id', $mahasiswa->kelas_id)
                ->orderByDesc('id')
                ->first();

        return $penugasan?->dosenWali;
    }

    /** Pengawas ruang tempat realisasi tervalidasi, tanpa duplikat. */
    private function namaPengawas(Mahasiswa $mahasiswa): string
    {
        $nama = Kompen::tervalidasi()
            ->with('ruang.pengawas')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->get()
            ->map(fn (Kompen $k) => $k->ruang?->pengawas?->nama_pengawas)
            ->filter()
            ->unique()
            ->values();

        return $nama->isEmpty() ? '-' : $nama->implode(', ');
    }
}
