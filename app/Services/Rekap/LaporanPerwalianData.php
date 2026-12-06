<?php

namespace App\Services\Rekap;

use App\Models\DosenWali;
use App\Models\Kelas;
use App\Models\PenugasanDosenWali;
use App\Models\Periode;
use App\Models\User;
use App\Services\CakupanKompen;
use App\Services\KompenHitung;
use App\Services\SemesterHelper;

/**
 * Menyusun data laporan kompensasi seluruh mahasiswa perwalian pada satu periode.
 * Mahasiswa yang sudah selesai tetap ikut supaya laporan menjadi patokan lengkap.
 * Dipakai laporan PDF; cakupan tetap mengikuti CakupanKompen.
 */
class LaporanPerwalianData
{
    /**
     * @return array{baris: array, keterangan: ?string, namaDosen: ?string, namaKelas: ?string}
     *   baris = [['nim','nama','prodi','kelas','dosen','wajib','terlaksana','sisa','status','label'], ...]
     *   keterangan = hanya diisi bila ada filter nyata; null berarti tidak ada baris keterangan.
     *   wajib/terlaksana/sisa adalah TOTAL lintas periode (aturan B08), bukan hanya periode terpilih.
     */
    public function ambil(User $user, Periode $periode, ?int $kelasId, ?int $dosenId): array
    {
        // ===== BAGIAN 1: mahasiswa dalam cakupan yang punya kewajiban aktif pada periode ini =====
        $kandidat = CakupanKompen::mahasiswa($user, $periode->id)
            ->whereHas('jumlahKompen', fn ($q) => $q
                ->where('periode_id', $periode->id)
                ->whereNull('dibatalkan_pada'))
            ->when($kelasId, fn ($q) => $q->where('kelas_id', $kelasId))
            ->when($dosenId, fn ($q) => $q->whereHas('kelas.penugasan', fn ($p) => $p
                ->where('dosen_wali_id', $dosenId)->where('periode_id', $periode->id)))
            ->with('kelas.prodi')
            ->get();

        $ids = $kandidat->pluck('id')->all();

        // ===== BAGIAN 2: nama dosen wali per kelas pada periode ini =====
        $dosenPeta = PenugasanDosenWali::with('dosenWali')
            ->where('periode_id', $periode->id)
            ->whereIn('kelas_id', $kandidat->pluck('kelas_id')->unique())
            ->get()
            ->mapWithKeys(fn ($p) => [$p->kelas_id => $p->dosenWali?->nama_dosen]);

        // ===== BAGIAN 3: total wajib/terlaksana/sisa lintas periode (B08) =====
        $ring = KompenHitung::ringkasanBanyak($ids, $periode->id);

        // ===== BAGIAN 4: baris tampilan =====
        $baris = $kandidat->map(function ($m) use ($ring, $dosenPeta, $periode) {
            $r = $ring[$m->id] ?? [
                'wajib' => 0, 'terlaksana' => 0, 'sisa' => 0,
                'status' => KompenHitung::TIDAK_ADA, 'label' => KompenHitung::label(KompenHitung::TIDAK_ADA),
            ];

            $k = $m->kelas;

            return [
                'nim'        => $m->nim,
                'nama'       => $m->nama_mahasiswa,
                'prodi'      => $k?->prodi?->nama_prodi ?? '-',
                'kelas'      => $k
                    ? SemesterHelper::hitungTampil((int) $k->angkatan, $periode) . $k->nama_kelas
                    : '-',
                'dosen'      => $dosenPeta[$m->kelas_id] ?? '-',   // kelas tanpa dosen wali: tanda strip
                'wajib'      => (int) $r['wajib'],
                'terlaksana' => (int) $r['terlaksana'],
                'sisa'       => (int) $r['sisa'],
                'status'     => $r['status'],
                'label'      => $r['label'],
                'urut'       => mb_strtolower($m->nama_mahasiswa),
                // Kunci urut (dibuang di akhir): semester angka agar 2A < 10A
                '_semester'  => $k ? SemesterHelper::hitung((int) $k->angkatan, $periode) : 0,
                '_huruf'     => (string) ($k?->nama_kelas ?? ''),
            ];
        })->sortBy([['_semester', 'asc'], ['_huruf', 'asc'], ['urut', 'asc']])->values();

        $baris = $baris->map(fn ($b) => array_diff_key($b, array_flip(['_semester', '_huruf'])))->values();

        // ===== BAGIAN 5: keterangan filter untuk kepala laporan =====
        $namaDosen = null;
        if ($dosenId) {
            $namaDosen = DosenWali::whereKey($dosenId)->value('nama_dosen');
        } elseif (CakupanKompen::dosenWali($user)) {
            $namaDosen = CakupanKompen::dosenWali($user)->nama_dosen;
        }

        $namaKelas = null;
        if ($kelasId && ($kls = Kelas::with('prodi')->find($kelasId))) {
            $namaKelas = SemesterHelper::hitungTampil((int) $kls->angkatan, $periode)
                . $kls->nama_kelas . ' - ' . ($kls->prodi?->nama_prodi ?? '-');
        }

        return [
            'baris'      => $baris->all(),
            'keterangan' => $this->keterangan($namaDosen, $namaKelas),
            'namaDosen'  => $namaDosen,
            'namaKelas'  => $namaKelas,
        ];
    }

    private function keterangan(?string $namaDosen, ?string $namaKelas): ?string
    {
        $bagian = [];

        if ($namaDosen) {
            $bagian[] = 'Dosen Wali: ' . $namaDosen;
        }

        if ($namaKelas) {
            $bagian[] = 'Kelas: ' . $namaKelas;
        }

        return $bagian ? implode(' | ', $bagian) : null;
    }
}
