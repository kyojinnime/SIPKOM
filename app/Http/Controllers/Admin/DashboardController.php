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
        // Dashboard selalu memakai periode aktif. Periode lama hanya boleh dibuka
        // lewat filter di Data Kompensasi, bukan ditampilkan seolah-olah masih aktif.
        $periode = Periode::yangAktif();

        $pesanBaru = PesanKonsultasi::where('sudah_dibaca', false)->count();

        // Belum ada periode: halaman tetap tampil dengan keadaan kosong
        if ($periode === null) {
            return view('admin.dashboard', [
                'periode' => null,
                'hitung' => ['total' => 0, 'selesai' => 0, 'belum' => 0, 'sisa' => 0],
                'ring' => [],
                'mahasiswaBesar' => collect(),
                'jumlahBesar' => 0,
                'kelasTanpa' => collect(),
                'jumlahKelasTanpa' => 0,
                'ambang' => (int) config('sipkom.ambang_merah_jam', 64),
                'pesanBaru' => $pesanBaru,
                'persen' => 0,
            ]);
        }

        // ===== Ringkasan mahasiswa berkompensasi pada periode aktif =====
        // Hanya id unik yang perlu diambil; penghitungan jam dikerjakan KompenHitung.
        $ids = JumlahKompen::where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->distinct()
            ->pluck('mahasiswa_id')
            ->all();

        $ring = KompenHitung::ringkasanBanyak($ids, $periode->id);

        $hitung = [
            'total' => 0,
            'selesai' => 0,
            'belum' => 0,
            'sisa' => 0,
        ];
        // Samakan dengan kartu Data Kompensasi: kewajiban yang dibatalkan/bernilai 0
        // tidak dihitung sebagai mahasiswa berkompensasi.
        $statusBerlaku = [KompenHitung::BELUM_MULAI, KompenHitung::BERJALAN, KompenHitung::SELESAI];
        foreach ($ring as $r) {
            if (! in_array($r['status'], $statusBerlaku, true)) {
                continue;
            }

            $hitung['total']++;
            if ($r['status'] === KompenHitung::SELESAI) {
                $hitung['selesai']++;
            } else {
                $hitung['belum']++;
            }
            $hitung['sisa'] += (int) $r['sisa'];
        }

        $persen = $hitung['total'] > 0
            ? (int) round($hitung['selesai'] / $hitung['total'] * 100)
            : 0;

        // ===== Tindak lanjut 1: mahasiswa dengan jam wajib mencapai ambang =====
        $ambang = (int) config('sipkom.ambang_merah_jam', 64);
        $mahasiswaBesar = JumlahKompen::with('mahasiswa.kelas.prodi')
            ->where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->where('jumlah_jam', '>=', $ambang)
            ->orderByDesc('jumlah_jam')
            ->limit(10)
            ->get();
        $jumlahBesar = JumlahKompen::where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->where('jumlah_jam', '>=', $ambang)
            ->count();

        // ===== Tindak lanjut 2: kelas aktif tanpa dosen wali pada periode aktif =====
        // Kelas yang sudah lulus atau belum mulai tidak ikut, sama seperti pemisahan
        // Aktif/Lulus/Belum Mulai di Kelola Kelas.
        // Jumlah kelas di kampus kecil, jadi penyaringan semester dilakukan setelah query.
        $tanpaWali = fn ($q) => $q->where('periode_id', $periode->id);

        $kandidatKelas = Kelas::with('prodi')
            ->whereDoesntHave('penugasan', $tanpaWali)
            ->withCount('mahasiswa')
            ->orderByDesc('mahasiswa_count')
            ->orderBy('nama_kelas')
            ->get();

        $aktifTanpaWali = $kandidatKelas
            ->filter(fn (Kelas $k) => $k->statusPada($periode) === Kelas::STATUS_AKTIF)
            ->values();

        $jumlahKelasTanpa = $aktifTanpaWali->count();
        $kelasTanpa = $aktifTanpaWali->take(10);

        return view('admin.dashboard', compact(
            'periode', 'hitung', 'ring', 'mahasiswaBesar', 'jumlahBesar',
            'kelasTanpa', 'jumlahKelasTanpa', 'ambang', 'pesanBaru', 'persen'
        ));
    }
}
