<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Models\Kompen;
use App\Models\Periode;
use App\Models\SesiRuang;
use App\Services\CakupanRuang;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * W6 Laporan per ruang (PDF).
 * Halaman filter dulu; bila ruang dipilih, PDF langsung diunduh.
 * Data kosong menampilkan pesan, bukan PDF kosong (S3-F15).
 */
class LaporanRuangController extends Controller
{
    public function unduh(Request $request)
    {
        $user = $request->user();
        $daftarRuang = CakupanRuang::ruang($user)->orderBy('nama_ruang')->get();
        $daftarPeriode = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();

        $ruangId = (int) $request->query('ruang');
        $periodeId = (int) $request->query('periode');
        $status = in_array($request->query('status'), ['selesai', 'semua'], true)
            ? $request->query('status')
            : 'semua';

        // Ruang yang diminta tetapi bukan miliknya: 403. Dicek SEBELUM cabang formulir
        // agar tidak ada kemungkinan ruang di luar cakupan lolos sebagai halaman biasa.
        if ($ruangId > 0 && ! $daftarRuang->contains('id', $ruangId)) {
            abort(403);
        }

        // Tanpa pilihan ruang: tampilkan formulir filter
        if ($ruangId === 0) {
            // Riwayat sesi ditampilkan di halaman filter agar laporan per sesi
            // bisa diunduh langsung dari halaman Laporan, bukan hanya dari Ruang Saya.
            $riwayatSesi = SesiRuang::with('ruang')
                ->whereIn('ruang_id', $daftarRuang->pluck('id'))
                ->orderByDesc('dibuka_pada')
                ->orderByDesc('id')
                ->limit(25)
                ->get();

            return view('pengawas.laporan.index', [
                'daftarRuang' => $daftarRuang,
                'daftarPeriode' => $daftarPeriode,
                'ruangId' => 0,
                'periodeId' => 0,
                'status' => 'semua',
                'riwayatSesi' => $riwayatSesi,
            ]);
        }

        $ruang = $daftarRuang->firstWhere('id', $ruangId);

        $baris = Kompen::with(['mahasiswa.kelas.prodi', 'jumlahKompen.periode', 'ruang'])
            // Laporan resmi hanya memuat jam yang benar-benar dihitung sistem.
            ->tervalidasi()
            ->where('ruang_id', $ruang->id)
            ->when($periodeId > 0, fn ($q) => $q->whereHas('jumlahKompen', fn ($j) => $j->where('periode_id', $periodeId)))
            ->when($status === 'selesai', fn ($q) => $q->where('status', 'selesai'))
            ->orderBy('tgl_kompen')
            ->orderBy('id')
            ->get();

        if ($baris->isEmpty()) {
            // Kembali ke formulir dengan pilihan filter dipertahankan, supaya pengguna
            // melihat filter mana yang kosong tanpa memilih ulang dari awal.
            return redirect()->route('pengawas.laporan', array_filter([
                'ruang' => $ruang->id,
                'periode' => $periodeId > 0 ? $periodeId : null,
                'status' => $status !== 'semua' ? $status : null,
            ]))
                ->with('galat', 'Tidak ada realisasi pada filter itu. Coba ubah periode atau status.');
        }

        $periode = $periodeId > 0 ? $daftarPeriode->firstWhere('id', $periodeId) : null;

        $data = [
            'ruang' => $ruang,
            'periode' => $periode,
            'status' => $status,
            'baris' => $baris,
            'dibuat' => now()->locale('id')->translatedFormat('j F Y H:i'),
            'pengawas' => $ruang->pengawas?->nama_pengawas,
        ];

        $namaBerkas = 'laporan-ruang-'.preg_replace('/[^a-z0-9]+/i', '-', mb_strtolower($ruang->nama_ruang)).'.pdf';

        $pdf = Pdf::loadView('pengawas.laporan.ruang', $data)
            ->setPaper('a4', 'landscape');

        // pratinjau=1: tampil di iframe halaman pratinjau, isi berkas tetap sama
        return $request->boolean('pratinjau') ? $pdf->stream($namaBerkas) : $pdf->download($namaBerkas);
    }
}
