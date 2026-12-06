<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Models\Kompen;
use App\Models\PengajuanKompen;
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
        $ruang = CakupanRuang::ruang($user)->get();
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

        $jamBulanIni = (int) Kompen::tervalidasi()
            ->whereIn('ruang_id', $ruangIds)
            ->whereMonth('tgl_kompen', now()->month)
            ->whereYear('tgl_kompen', now()->year)
            ->sum('jumlah_jam_pelaksanaan');

        $pengajuanMenunggu = PengajuanKompen::whereIn('ruang_id', $ruangIds)->menunggu()->count();

        $terbaru = Kompen::with(['mahasiswa', 'ruang'])
            ->whereIn('ruang_id', $ruangIds)
            ->orderByDesc('tgl_kompen')->orderByDesc('id')
            ->limit(8)->get();

        return view('pengawas.dashboard', [
            'ruangDipegang' => $ruang->count(),
            'ruangDibuka'   => $ruang->where('aktif', true)->where('status_tersedia', true)->count(),
            'mahasiswaBerjalan' => $berjalan,
            'jamBulanIni'   => $jamBulanIni,
            'pengajuanMenunggu' => $pengajuanMenunggu,
            'terbaru'       => $terbaru,
            'bulan'         => now()->locale('id')->translatedFormat('F Y'),
            // Admin tidak boleh membuka /lokasi-saya (khusus pengawas); admin mengatur ruang di Data Master
            'urlLokasi'     => $user->role === 'admin' ? route('admin.ruang.index') : route('pengawas.lokasi'),
            'labelLokasi'   => $user->role === 'admin' ? 'Kelola ruang' : 'Kelola lokasi',
        ]);
    }
}
