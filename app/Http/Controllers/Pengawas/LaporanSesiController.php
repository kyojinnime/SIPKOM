<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Models\Kompen;
use App\Models\PengajuanKompen;
use App\Models\SesiRuang;
use App\Services\CakupanRuang;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * W6b Laporan satu sesi buka kompen (PDF).
 *
 * Menjawab kebutuhan "kalau hari ini buka kompen, ada PDF-nya": satu sesi =
 * satu kali pengawas membuka ruang. Isinya pengajuan yang diterima pada sesi itu
 * dan realisasi jam yang dicatat dari pengajuan tersebut.
 *
 * Data kosong tetap menghasilkan PDF (bukan pengalihan), karena laporan sesi
 * kosong masih berguna sebagai bukti bahwa ruang dibuka tanpa peserta.
 */
class LaporanSesiController extends Controller
{
    public function unduh(Request $request, SesiRuang $sesi): Response
    {
        $sesi->load('ruang.pengawas', 'ruang.pengawasKedua');

        // Pengawas hanya sesi di ruang yang dipegangnya; admin semua ruang
        abort_if($sesi->ruang === null, 404);
        abort_unless(CakupanRuang::bolehAkses($request->user(), $sesi->ruang), 403);

        $pengajuan = PengajuanKompen::with(['mahasiswa.kelas.prodi'])
            ->where('sesi_ruang_id', $sesi->id)
            // Selesai di ruang tetap peserta sesi ini; riwayat dan jamnya tidak boleh hilang.
            ->whereIn('status', [PengajuanKompen::DITERIMA, PengajuanKompen::SELESAI])
            ->orderBy('diproses_pada')
            ->orderBy('id')
            ->get();

        // Realisasi diikat ke pengajuan, jadi hanya jam dari peserta sesi ini
        $realisasi = Kompen::with(['mahasiswa.kelas.prodi', 'ruang'])
            ->whereIn('pengajuan_id', $pengajuan->pluck('id'))
            ->orderBy('tgl_kompen')
            ->orderBy('id')
            ->get();

        $data = [
            'sesi' => $sesi,
            'ruang' => $sesi->ruang,
            'pengajuan' => $pengajuan,
            'realisasi' => $realisasi,
            'totalJam' => (int) $realisasi->sum('jumlah_jam_pelaksanaan'),
            'dibuat' => now()->locale('id')->translatedFormat('j F Y H:i'),
        ];

        $namaBerkas = 'laporan-sesi-'.$sesi->id.'-'
            .preg_replace('/[^a-z0-9]+/i', '-', mb_strtolower($sesi->ruang->nama_ruang)).'.pdf';

        $pdf = Pdf::loadView('pengawas.laporan.sesi', $data)
            ->setPaper('a4', 'landscape');

        // pratinjau=1: tampil di iframe halaman pratinjau, isi berkas tetap sama
        return $request->boolean('pratinjau') ? $pdf->stream($namaBerkas) : $pdf->download($namaBerkas);
    }
}
