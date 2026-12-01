<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\PesanKonsultasi;
use App\Services\KompenHitung;
use Illuminate\View\View;

/**
 * Dashboard admin: ringkasan periode aktif dan tindak lanjut.
 * Fokus pada hal yang perlu dikerjakan admin, bukan angka biasa:
 * kelas tanpa dosen wali, mahasiswa dengan jam wajib besar, dan pesan konsultasi baru.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        $periode = Periode::yangAktif()
            ?? Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->first();

        $pesanBaru = PesanKonsultasi::where('sudah_dibaca', false)->count();

        // Belum ada periode: halaman tetap tampil dengan keadaan kosong
        if ($periode === null) {
            return view('admin.dashboard', [
                'periode' => null,
                'hitung' => ['total' => 0, 'selesai' => 0, 'belum' => 0, 'sisa' => 0],
                'ring' => [],
                'mahasiswaBesar' => collect(),
                'kelasTanpa' => collect(),
                'jumlahKelasTanpa' => 0,
                'ambang' => (int) config('sipkom.ambang_merah_jam', 64),
                'pesanBaru' => $pesanBaru,
            ]);
        }

        // ===== Ringkasan mahasiswa berkompensasi pada periode aktif =====
        $baris = JumlahKompen::where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->get(['mahasiswa_id']);

        $ids = $baris->pluck('mahasiswa_id')->unique()->values()->all();
        $ring = KompenHitung::ringkasanBanyak($ids, $periode->id);

        $hitung = [
            'total' => count($ids),
            'selesai' => 0,
            'belum' => 0,
            'sisa' => 0,
        ];
        foreach ($ring as $r) {
            if ($r['status'] === KompenHitung::SELESAI) {
                $hitung['selesai']++;
            } else {
                $hitung['belum']++;
            }
            $hitung['sisa'] += (int) $r['sisa'];
        }

        // ===== Tindak lanjut 1: mahasiswa dengan jam wajib mencapai ambang =====
        $ambang = (int) config('sipkom.ambang_merah_jam', 64);
        $mahasiswaBesar = JumlahKompen::with('mahasiswa.kelas.prodi')
            ->where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->where('jumlah_jam', '>=', $ambang)
            ->orderByDesc('jumlah_jam')
            ->limit(10)
            ->get();

        // ===== Tindak lanjut 2: kelas tanpa dosen wali pada periode aktif =====
        // Termasuk kelas yang dosen walinya baru dilepas karena akunnya dinonaktifkan,
        // jadi admin tidak bisa lupa menetapkan pengganti.
        $tanpaWali = fn ($q) => $q->where('periode_id', $periode->id);

        $kelasTanpa = Kelas::with('prodi')
            ->whereDoesntHave('penugasan', $tanpaWali)
            ->withCount('mahasiswa')
            ->orderByDesc('mahasiswa_count')
            ->orderBy('nama_kelas')
            ->limit(10)
            ->get();

        $jumlahKelasTanpa = Kelas::whereDoesntHave('penugasan', $tanpaWali)->count();

        return view('admin.dashboard', compact(
            'periode', 'hitung', 'ring', 'mahasiswaBesar', 'kelasTanpa', 'jumlahKelasTanpa', 'ambang', 'pesanBaru'
        ));
    }
}
