<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\Kompen;
use App\Models\Mahasiswa;
use App\Models\Periode;
use App\Services\KompenHitung;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan kompensasi milik mahasiswa sendiri.
 * Berisi riwayat realisasi lintas ruang (satu mahasiswa bisa kompen di banyak ruang),
 * bisa disaring per periode atau rentang tanggal, dan selalu bisa diunduh
 * sebagai bukti progres walau sisa jam belum 0.
 */
class LaporanMahasiswaController extends Controller
{
    /** Halaman filter dan pratinjau riwayat. */
    public function index(Request $request): View
    {
        $mahasiswa = $this->mahasiswa($request);

        $periodeId = (int) $request->query('periode');
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));

        $daftarPeriode = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();
        $periodeId = $daftarPeriode->contains('id', $periodeId) ? $periodeId : 0;

        // Rentang terbalik dirapikan agar hasil tidak kosong tanpa alasan
        if ($dari && $sampai && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $baris = $mahasiswa ? $this->baris($mahasiswa->id, $periodeId, $dari, $sampai) : collect();

        return view('mahasiswa.laporan', [
            'mahasiswa' => $mahasiswa,
            'ring' => $mahasiswa ? KompenHitung::ringkasan($mahasiswa) : null,
            'daftarPeriode' => $daftarPeriode,
            'periodeId' => $periodeId,
            'dari' => $dari,
            'sampai' => $sampai,
            'baris' => $baris,
            'perRuang' => $this->perRuang($baris),
            'totalJam' => (int) $baris->sum('jumlah_jam_pelaksanaan'),
        ]);
    }

    /** Unduh PDF riwayat sesuai filter yang sama dengan halaman. */
    public function pdf(Request $request): Response
    {
        $mahasiswa = $this->mahasiswa($request);
        abort_if($mahasiswa === null, 404);

        $periodeId = (int) $request->query('periode');
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));

        $periode = $periodeId > 0 ? Periode::find($periodeId) : null;
        if ($periode === null) {
            $periodeId = 0;
        }

        if ($dari && $sampai && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $baris = $this->baris($mahasiswa->id, $periodeId, $dari, $sampai);

        $data = [
            'mahasiswa' => $mahasiswa,
            'ring' => KompenHitung::ringkasan($mahasiswa),
            'periode' => $periode,
            'dari' => $dari,
            'sampai' => $sampai,
            'baris' => $baris,
            'perRuang' => $this->perRuang($baris),
            'totalJam' => (int) $baris->sum('jumlah_jam_pelaksanaan'),
            'dibuat' => now()->locale('id')->translatedFormat('j F Y H:i'),
        ];

        $pdf = Pdf::loadView('mahasiswa.laporan-pdf', $data)->setPaper('a4', 'portrait');
        $nama = 'laporan-kompensasi-'.$mahasiswa->nim.'.pdf';

        // pratinjau=1: tampil di iframe halaman pratinjau, isi berkas tetap sama
        return $request->boolean('pratinjau') ? $pdf->stream($nama) : $pdf->download($nama);
    }

    /** Mahasiswa milik akun yang login; null bila datanya belum terdaftar. */
    private function mahasiswa(Request $request): ?Mahasiswa
    {
        return Mahasiswa::with('kelas.prodi', 'user')
            ->where('user_id', $request->user()->id)
            ->first();
    }

    /** Realisasi tervalidasi milik mahasiswa, sudah disaring periode dan rentang tanggal. */
    private function baris(int $mahasiswaId, int $periodeId, ?string $dari, ?string $sampai)
    {
        return Kompen::tervalidasi()
            ->with('ruang')
            ->where('mahasiswa_id', $mahasiswaId)
            ->when($periodeId > 0, fn ($q) => $q->whereHas(
                'jumlahKompen', fn ($j) => $j->where('periode_id', $periodeId)
            ))
            ->when($dari, fn ($q) => $q->whereDate('tgl_kompen', '>=', $dari))
            ->when($sampai, fn ($q) => $q->whereDate('tgl_kompen', '<=', $sampai))
            ->orderBy('tgl_kompen')
            ->orderBy('id')
            ->get();
    }

    /** Rekap per ruang: jumlah catatan dan total jam, urut nama ruang. */
    private function perRuang($baris)
    {
        return $baris->groupBy(fn (Kompen $k) => $k->ruang?->nama_ruang ?? '-')
            ->map(fn ($rows, $nama) => [
                'ruang' => $nama,
                'jumlah' => $rows->count(),
                'jam' => (int) $rows->sum('jumlah_jam_pelaksanaan'),
            ])
            ->sortKeys()
            ->values();
    }

    /** Tanggal query dalam format Y-m-d, atau null bila kosong/tidak valid. */
    private function tanggal($nilai): ?string
    {
        if (! is_string($nilai) || trim($nilai) === '') {
            return null;
        }

        $waktu = strtotime($nilai);

        return $waktu === false ? null : date('Y-m-d', $waktu);
    }
}
