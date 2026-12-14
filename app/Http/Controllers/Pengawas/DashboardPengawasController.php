<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Models\Kompen;
use App\Models\PengajuanKompen;
use App\Models\Ruang;
use App\Services\CakupanRuang;
use App\Services\KompenHitung;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * W1 Dashboard pengawas: empat kartu ringkasan.
 * Semua angka dibatasi ruang yang dipegang akun ini (admin: semua ruang).
 */
class DashboardPengawasController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $ruang = CakupanRuang::ruang($user)
            ->with(['sesiTerbuka' => fn ($q) => $q->withCount('pengajuanAktif as aktif_count')])
            ->orderBy('nama_ruang')
            ->get();
        $ruangIds = $ruang->pluck('id');

        // Mahasiswa yang masih diterima di ruang ini dan punya sisa jam.
        // Sumbernya pengajuan aktif, bukan baris realisasi: mahasiswa yang sudah
        // diselesaikan (walau realisasinya masih tersimpan) tidak boleh terus
        // dihitung sebagai mahasiswa berjalan.
        $mahasiswaIds = PengajuanKompen::whereIn('ruang_id', $ruangIds)
            ->where('status', PengajuanKompen::DITERIMA)
            ->distinct()->pluck('mahasiswa_id')->all();

        $ring = KompenHitung::ringkasanBanyak($mahasiswaIds);
        $berjalan = collect($ring)->filter(fn ($r) => $r['sisa'] > 0)->count();

        // Rincian status dan sisa jam memakai $ring yang sudah dihitung (tanpa query baru).
        $perStatus = collect($ring)->countBy('status');
        $statusRingkas = [
            'belum_mulai' => (int) $perStatus->get(KompenHitung::BELUM_MULAI, 0),
            'berjalan'    => (int) $perStatus->get(KompenHitung::BERJALAN, 0),
            'selesai'     => (int) $perStatus->get(KompenHitung::SELESAI, 0),
        ];
        $totalSisa = array_sum(array_column($ring, 'sisa'));
        $totalWajib = array_sum(array_column($ring, 'wajib'));
        $totalTerlaksana = array_sum(array_column($ring, 'terlaksana'));
        $persenJam = $totalWajib > 0
            ? min(100, (int) round($totalTerlaksana / $totalWajib * 100))
            : 0;

        // Ruang penuh memakai definisi yang sama dengan halaman publik:
        // ruang aktif, sesi terbuka, kuota > 0, dan pengajuan aktif sudah memenuhi kuota.
        $ruangPenuh = $ruang->filter(function (Ruang $r) {
            $sesi = $r->sesiTerbuka;

            return $r->aktif
                && $r->status_tersedia
                && $sesi !== null
                && $sesi->kuota > 0
                && (int) ($sesi->aktif_count ?? 0) >= $sesi->kuota;
        })->count();

        $jamBulanIni = (int) Kompen::tervalidasi()
            ->whereIn('ruang_id', $ruangIds)
            ->whereMonth('tgl_kompen', now()->month)
            ->whereYear('tgl_kompen', now()->year)
            ->sum('jumlah_jam_pelaksanaan');

        $pengajuanMenunggu = PengajuanKompen::whereIn('ruang_id', $ruangIds)->menunggu()->count();

        // Hanya diambil bila ada, agar dashboard tanpa antrean tidak menambah query.
        $pengajuanMenungguTerbaru = $pengajuanMenunggu > 0
            ? PengajuanKompen::with(['mahasiswa', 'ruang'])
                ->whereIn('ruang_id', $ruangIds)
                ->menunggu()
                ->orderBy('batas_waktu')
                ->limit(5)
                ->get()
            : collect();

        $terbaru = Kompen::with(['mahasiswa', 'ruang'])
            ->whereIn('ruang_id', $ruangIds)
            ->orderByDesc('tgl_kompen')->orderByDesc('id')
            ->limit(8)->get();

        return view('pengawas.dashboard', [
            'ruang'         => $ruang,
            'ruangDipegang' => $ruang->count(),
            'labelRuang'    => $user->role === 'admin' ? 'Total ruang' : 'Ruang dipegang',
            'ruangDibuka'   => $ruang->where('aktif', true)->where('status_tersedia', true)->count(),
            'ruangPenuh'    => $ruangPenuh,
            'mahasiswaBerjalan' => $berjalan,
            'statusRingkas' => $statusRingkas,
            'totalSisa'     => $totalSisa,
            'totalWajib'    => $totalWajib,
            'totalTerlaksana' => $totalTerlaksana,
            'persenJam'     => $persenJam,
            'jamBulanIni'   => $jamBulanIni,
            'pengajuanMenunggu' => $pengajuanMenunggu,
            'pengajuanMenungguTerbaru' => $pengajuanMenungguTerbaru,
            'terbaru'       => $terbaru,
            'bulan'         => now()->locale('id')->translatedFormat('F Y'),
            // Admin tidak boleh membuka /lokasi-saya (khusus pengawas); admin mengatur ruang di Data Master
            'urlLokasi'     => $user->role === 'admin' ? route('admin.ruang.index') : route('pengawas.lokasi'),
            'labelLokasi'   => $user->role === 'admin' ? 'Kelola ruang' : 'Kelola lokasi',
        ]);
    }
}
