<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\FormKompensasiArsip;
use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\KompenBukti;
use App\Models\Mahasiswa;
use App\Models\PengajuanKompen;
use App\Services\KompenHitung;
use App\Services\Kompen\TampilanKumulatif;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M2 Data Kompen mahasiswa: jam wajib per periode, terlaksana, sisa total,
 * status, dan riwayat realisasi beserta bukti. Cakupan hanya data diri sendiri.
 */
class DataKompenMahasiswaController extends Controller
{
    private const MAKS_RIWAYAT = 200;

    public function index(Request $request): View
    {
        $mahasiswa = Mahasiswa::with('kelas.prodi', 'user')
            ->where('user_id', $request->user()->id)
            ->first();

        // Akun mahasiswa tanpa data master: tampilkan keadaan kosong, bukan 404
        if ($mahasiswa === null) {
            return view('mahasiswa.data-kompen', [
                'mahasiswa' => null,
                'ring'      => null,
                'persen'    => 0,
                'kewajiban' => collect(),
                'riwayat'   => collect(),
                'pengajuanAktif' => collect(),
                'riwayatPengajuan' => collect(),
                'arsip' => collect(),
            ]);
        }

        $ring = KompenHitung::ringkasan($mahasiswa);
        $tampilan = TampilanKumulatif::untuk($mahasiswa, $ring);
        $persen = $tampilan['persen'];

        // Jam terlaksana per kewajiban, satu query
        $perKewajiban = KompenHitung::terlaksanaPerKewajiban([$mahasiswa->id]);

        $kewajiban = JumlahKompen::with('periode')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->get()
            ->sortByDesc(fn ($b) => $b->periode->tahun_ajaran . $b->periode->semester)
            ->values()
            ->map(fn (JumlahKompen $b) => [
                'periode'    => ucfirst($b->periode->semester) . ' ' . $b->periode->tahun_ajaran,
                'jam'        => (int) $b->jumlah_jam,
                'kumulatif'  => $b->jumlah_kumulatif,
                'terlaksana' => (int) ($perKewajiban[$b->id] ?? 0),
                'sisa'       => max(0, (int) $b->jumlah_jam - (int) ($perKewajiban[$b->id] ?? 0)),
                'batal'      => $b->dibatalkan_pada !== null,
                'alasan'     => $b->alasan_batal,
                'ket'        => $b->keterangan,
            ]);

        // Riwayat dikelompokkan per pencatatan; pencatatan lama tanpa kelompok_id tampil per baris
        $riwayat = Kompen::with('ruang')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->orderByDesc('tgl_kompen')->orderByDesc('id')
            ->limit(self::MAKS_RIWAYAT)->get()
            ->groupBy(fn (Kompen $k) => $k->kelompok_id ?: 'baris-' . $k->id)
            ->map(function ($rows) {
                $pertama = $rows->first();

                $bukti = $pertama->kelompok_id
                    ? KompenBukti::where('kelompok_id', $pertama->kelompok_id)->orderBy('id')->get()
                    : collect();

                return [
                    'tanggal'  => $pertama->tgl_kompen?->locale('id')->translatedFormat('j F Y'),
                    'ruang'    => $pertama->ruang?->nama_ruang ?? '-',
                    'jam'      => (int) $rows->sum('jumlah_jam_pelaksanaan'),
                    'mulai'    => $pertama->jam_mulai ? substr($pertama->jam_mulai, 0, 5) : null,
                    'selesai'  => $pertama->jam_selesai ? substr($pertama->jam_selesai, 0, 5) : null,
                    'kegiatan' => $pertama->kegiatan,
                    'bukti'    => $bukti,
                ];
            })
            ->values();

        $pengajuan = PengajuanKompen::with(['ruang', 'sesi'])
            ->where('mahasiswa_id', $mahasiswa->id)
            ->orderByDesc('id')->limit(30)->get();

        $arsip = FormKompensasiArsip::where('mahasiswa_id', $mahasiswa->id)
            ->orderByDesc('id')->get();

        return view('mahasiswa.data-kompen', [
            'mahasiswa' => $mahasiswa,
            'ring'      => $ring,
            'tampilan'  => $tampilan,
            'persen'    => $persen,
            'kewajiban' => $kewajiban,
            'riwayat'   => $riwayat,
            'pengajuanAktif' => $pengajuan->whereIn('status', PengajuanKompen::STATUS_AKTIF)->values(),
            'riwayatPengajuan' => $pengajuan,
            'arsip' => $arsip,
        ]);
    }
}
