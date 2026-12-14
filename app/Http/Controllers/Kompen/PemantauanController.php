<?php

namespace App\Http\Controllers\Kompen;

use App\Http\Controllers\Controller;
use App\Models\JumlahKompen;
use App\Models\PengajuanKompen;
use App\Models\Periode;
use App\Services\CakupanKompen;
use App\Services\KompenHitung;
use App\Services\UkuranHalaman;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Pemantauan mahasiswa perwalian untuk dosen wali (dan admin).
 *
 * Bukan dashboard: isinya tindak lanjut — siapa yang belum mulai, siapa yang
 * mendekati selesai, dan pengajuan aktif mahasiswa perwalian yang perlu
 * ditanggapi pengawas. Semua dibatasi CakupanKompen, jadi dosen wali hanya
 * melihat kelas yang ditugaskan kepadanya.
 */
class PemantauanController extends Controller
{
    private const STATUS_FILTER = ['belum_mulai', 'berjalan', 'selesai'];

    public function index(Request $request): View
    {
        $data = $this->susun($request);

        // Alasan halaman tidak bisa menampilkan data (tanpa periode / tanpa profil dosen)
        if ($data['pesanBlokir'] !== null) {
            return view('kompen.pemantauan', [
                'pesanBlokir' => $data['pesanBlokir'],
                'admin' => $data['admin'],
            ]);
        }

        // Pagination manual atas koleksi yang sudah disaring
        $perHalaman = UkuranHalaman::dari($request->query('per_page'));
        $totalTampil = $data['disaring']->count();
        $terakhir = max(1, (int) ceil($totalTampil / $perHalaman));
        $halaman = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $terakhir);
        $daftar = (new LengthAwarePaginator(
            $data['disaring']->forPage($halaman, $perHalaman)->values(),
            $totalTampil,
            $perHalaman,
            $halaman,
            ['path' => $request->url()]
        ))->withQueryString();

        return view('kompen.pemantauan', [
            'admin' => $data['admin'],
            'daftarPeriode' => $data['daftarPeriode'],
            'periodeId' => $data['periodeId'],
            'periode' => $data['periode'],
            'status' => $data['status'],
            'q' => $data['q'],
            'hitung' => $data['hitung'],
            'hitungStatus' => $data['hitungStatus'],
            'daftar' => $daftar,
            'perHalaman' => $perHalaman,
            'ukuranHalaman' => UkuranHalaman::PILIHAN,
            'totalTampil' => $totalTampil,
            'pengajuanTerbaru' => $data['pengajuanTerbaru'],
        ]);
    }

    /** Menyusun semua data pemantauan sesuai filter. */
    private function susun(Request $request): array
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $user = $request->user();
        $admin = CakupanKompen::semua($user);

        $daftarPeriode = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();

        // Alasan halaman tidak bisa menampilkan data. Sama dengan Data Kompensasi
        // agar dosen tanpa profil tidak melihat daftar kosong yang membingungkan.
        $pesanBlokir = null;
        if (! $admin && CakupanKompen::dosenWali($user) === null) {
            $pesanBlokir = 'Data dosen wali untuk akun Anda belum terdaftar. Hubungi admin.';
        } elseif ($daftarPeriode->isEmpty()) {
            $pesanBlokir = $admin
                ? 'Belum ada periode. Buat periode di menu Kelola Data, Periode.'
                : 'Belum ada periode. Hubungi admin.';
        }

        if ($pesanBlokir !== null) {
            return [
                'admin' => $admin,
                'pesanBlokir' => $pesanBlokir,
                'daftarPeriode' => $daftarPeriode,
                'periodeId' => null,
                'periode' => null,
                'status' => 'semua',
                'q' => '',
                'hitung' => ['total' => 0, 'selesai' => 0, 'berjalan' => 0, 'belum' => 0, 'sisa' => 0, 'menunggu' => 0],
                'hitungStatus' => collect(),
                'disaring' => collect(),
                'pengajuanTerbaru' => collect(),
            ];
        }

        // Tanpa pilihan: pakai periode aktif (atau periode terbaru)
        $nilaiPeriode = $request->query('periode');
        $periodeId = is_scalar($nilaiPeriode) ? (int) $nilaiPeriode : 0;
        if (! $daftarPeriode->contains('id', $periodeId)) {
            $periodeId = Periode::yangAktif()?->id ?? $daftarPeriode->first()?->id;
        }
        $periode = $daftarPeriode->firstWhere('id', $periodeId);

        $nilaiStatus = $request->query('status');
        $status = is_string($nilaiStatus) && in_array($nilaiStatus, self::STATUS_FILTER, true)
            ? $nilaiStatus
            : 'semua';

        // Simpan teks asli untuk kotak pencarian; versi huruf kecil dipakai mencocokkan.
        // Nilai berbentuk array (mis. ?q[]=x) diabaikan agar tidak memicu galat konversi.
        $nilaiQ = $request->query('q', '');
        $qAsli = is_scalar($nilaiQ) ? trim(mb_substr((string) $nilaiQ, 0, 50)) : '';
        $q = mb_strtolower($qAsli);

        // ===== Daftar mahasiswa perwalian pada periode ini =====
        $pengajuans = PengajuanKompen::aktif()
            ->whereIn('mahasiswa_id', CakupanKompen::mahasiswa($user, $periodeId)->select('mahasiswa.id'))
            ->select(['id', 'ruang_id', 'mahasiswa_id', 'status', 'tanggal_rencana', 'batas_waktu', 'diproses_pada', 'selesai_pada'])
            ->with(['ruang:id,nama_ruang', 'mahasiswa:id,nim,nama_mahasiswa'])
            ->orderByDesc('id')
            ->get();

        $pengajuanPerMahasiswa = $pengajuans->groupBy('mahasiswa_id');

        // Satu baris per mahasiswa: jam wajib, terlaksana, sisa, status
        $baris = JumlahKompen::query()
            ->where('periode_id', $periodeId)
            ->whereIn('mahasiswa_id', CakupanKompen::mahasiswa($user, $periodeId)->select('mahasiswa.id'))
            ->with('mahasiswa.kelas.prodi')
            ->get()
            ->groupBy('mahasiswa_id');

        $ring = KompenHitung::ringkasanBanyak($baris->keys()->all(), $periodeId);

        $semua = $baris
            ->map(function ($rows, $mid) use ($ring, $pengajuanPerMahasiswa, $periode) {
                $m = $rows->first()->mahasiswa;
                $r = $ring[$mid] ?? [
                    'wajib' => 0, 'terlaksana' => 0, 'sisa' => 0,
                    'status' => KompenHitung::TIDAK_ADA, 'label' => '-',
                ];

                $aktif = $pengajuanPerMahasiswa->get($mid, collect());

                return [
                    'mahasiswa_id' => (int) $mid,
                    'nim' => $m->nim,
                    'nama' => $m->nama_mahasiswa,
                    'inisial' => mb_strtoupper(mb_substr($m->nama_mahasiswa, 0, 1)),
                    'kelas' => $m->kelas?->labelPada($periode) ?? '-',
                    'wajib' => $r['wajib'],
                    'terlaksana' => $r['terlaksana'],
                    'sisa' => $r['sisa'],
                    'persen' => $r['wajib'] > 0 ? min(100, (int) round($r['terlaksana'] / $r['wajib'] * 100)) : 0,
                    'status' => $r['status'],
                    'label' => $r['label'],
                    'pengajuan' => $aktif->count(),
                    'pengajuan_menunggu' => $aktif->where('status', PengajuanKompen::MENUNGGU)->count(),
                    'cari' => mb_strtolower($m->nama_mahasiswa.' '.$m->nim),
                ];
            })
            ->sortBy('nama')
            ->values();

        // ===== Ringkasan =====
        $hitung = [
            'total' => $semua->count(),
            'selesai' => $semua->where('status', KompenHitung::SELESAI)->count(),
            'berjalan' => $semua->where('status', KompenHitung::BERJALAN)->count(),
            'belum' => $semua->where('status', KompenHitung::BELUM_MULAI)->count(),
            'sisa' => (int) $semua->sum('sisa'),
            'menunggu' => (int) $semua->sum('pengajuan_menunggu'),
        ];

        // ===== Filter tampilan =====
        // Pencarian lebih dulu, lalu status. Hitungan per status mengikuti pencarian
        // (bukan status aktif) supaya angka di tab tetap masuk akal.
        $hasilCari = $q === ''
            ? $semua
            : $semua->filter(fn ($m) => str_contains($m['cari'], $q))->values();
        $hitungStatus = $hasilCari->countBy('status');
        $disaring = $status === 'semua'
            ? $hasilCari
            : $hasilCari->where('status', $status)->values();

        return [
            'admin' => $admin,
            'pesanBlokir' => null,
            'daftarPeriode' => $daftarPeriode,
            'periodeId' => $periodeId,
            'periode' => $periode,
            'status' => $status,
            'q' => $qAsli,
            'hitung' => $hitung,
            'hitungStatus' => $hitungStatus,
            'disaring' => $disaring,
            'pengajuanTerbaru' => $pengajuans->take(10)->values(),
        ];
    }
}
