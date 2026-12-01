<?php

namespace App\Services;

use App\Models\Kompen;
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
     *   jumlah_jam: int, prodi: string, dosen_wali: string, pengawas: string,
     *   baris: array, total_baris: int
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

        $baris = $this->barisPelaksanaan($mahasiswa, (int) $ring['wajib']);

        return [
            'mahasiswa' => $mahasiswa,
            'ring' => $ring,
            'semester' => $labelSemester,
            'tingkat' => $tingkat ?? '-',
            'jumlah_jam' => (int) $ring['wajib'],
            'prodi' => $mahasiswa->kelas?->prodi?->nama_prodi ?? '-',
            'dosen_wali' => $this->namaDosenWali($mahasiswa, $periode),
            'pengawas' => $this->namaPengawas($mahasiswa),
            'baris' => $baris,
            'total_baris' => count($baris),
        ];
    }

    /**
     * Baris tabel pelaksanaan, ditambah baris kosong sampai MIN_BARIS.
     * Sisa jam dihitung berjalan: jam wajib total dikurangi tiap pelaksanaan.
     */
    private function barisPelaksanaan(Mahasiswa $mahasiswa, int $jamWajib): array
    {
        $realisasi = Kompen::tervalidasi()
            ->with('ruang.pengawas')
            ->where('mahasiswa_id', $mahasiswa->id)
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

    /** Nama dosen wali pengampu kelas pada periode aktif, atau penugasan terakhir bila tidak ada. */
    private function namaDosenWali(Mahasiswa $mahasiswa, ?Periode $periode): string
    {
        if (! $mahasiswa->kelas_id) {
            return '-';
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

        return $penugasan?->dosenWali?->nama_dosen ?? '-';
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
