<?php

namespace App\Services\Rekap;

use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\User;
use App\Services\CakupanKompen;
use App\Services\KompenHitung;
use App\Services\SemesterHelper;

/**
 * Menyusun data laporan kompensasi seluruh mahasiswa perwalian pada satu periode.
 * Berbeda dengan RekapSisaData, mahasiswa yang sudah selesai tetap ikut.
 * Dipakai laporan PDF; cakupan tetap mengikuti CakupanKompen.
 */
class LaporanPerwalianData
{
    /**
     * @return array{baris: array, keterangan: string, namaDosen: ?string, namaKelas: ?string}
     *   baris = [['nim','nama','prodi','kelas','wajib','terlaksana','sisa','status','label'], ...]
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

        // ===== BAGIAN 2: jam wajib periode ini, lalu total terlaksana/sisa/status =====
        $wajibPeriode = JumlahKompen::whereIn('mahasiswa_id', $ids)
            ->where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->selectRaw('mahasiswa_id, SUM(jumlah_jam) AS jam')
            ->groupBy('mahasiswa_id')
            ->pluck('jam', 'mahasiswa_id');

        $ring = KompenHitung::ringkasanBanyak($ids, $periode->id);

        // ===== BAGIAN 3: baris tampilan =====
        $baris = $kandidat->map(function ($m) use ($wajibPeriode, $ring, $periode) {
            $r = $ring[$m->id] ?? [
                'terlaksana' => 0, 'sisa' => 0,
                'status' => KompenHitung::TIDAK_ADA, 'label' => KompenHitung::label(KompenHitung::TIDAK_ADA),
            ];

            return [
                'nim'        => $m->nim,
                'nama'       => $m->nama_mahasiswa,
                'prodi'      => $m->kelas?->prodi?->nama_prodi ?? '-',
                'kelas'      => $m->kelas
                    ? SemesterHelper::hitungTampil((int) $m->kelas->angkatan, $periode) . $m->kelas->nama_kelas
                    : '-',
                'wajib'      => (int) ($wajibPeriode[$m->id] ?? 0),
                'terlaksana' => (int) $r['terlaksana'],
                'sisa'       => (int) $r['sisa'],
                'status'     => $r['status'],
                'label'      => $r['label'],
                'urut'       => mb_strtolower($m->nama_mahasiswa),
            ];
        })->sortBy([['kelas', 'asc'], ['urut', 'asc']])->values();

        // ===== BAGIAN 4: keterangan filter untuk kepala laporan =====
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

    private function keterangan(?string $namaDosen, ?string $namaKelas): string
    {
        $bagian = [];

        if ($namaDosen) {
            $bagian[] = 'Dosen Wali: ' . $namaDosen;
        } else {
            $bagian[] = 'Semua Dosen Wali';
        }

        if ($namaKelas) {
            $bagian[] = 'Kelas: ' . $namaKelas;
        }

        return implode(' | ', $bagian);
    }
}
