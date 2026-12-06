<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Models\Kompen;
use App\Models\KompenBukti;
use App\Models\PengajuanKompen;
use App\Models\Periode;
use App\Services\CakupanRuang;
use App\Services\KompenHitung;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * W4 Data kompensasi diawasi.
 *
 * Daftar mahasiswa bersumber dari PENGAJUAN YANG DITERIMA di ruang yang dipegang,
 * bukan dari semua baris kompen. Dengan begitu pengawas hanya melihat orang yang
 * memang tercatat di ruangnya, dan mudah dicari.
 *
 * Data lama (realisasi sebelum fitur pengajuan ada, tanpa pengajuan_id) tetap
 * tersedia lewat ?lama=1 agar riwayat tidak hilang, tetapi tidak memenuhi daftar
 * harian.
 */
class PengawasanController extends Controller
{
    private const PER_HALAMAN = 25;

    private const STATUS_FILTER = ['belum_mulai', 'berjalan', 'selesai'];

    public function index(Request $request): View
    {
        $user = $request->user();

        $daftarRuang = CakupanRuang::ruang($user)->orderBy('nama_ruang')->get();
        $ruangIds = $daftarRuang->pluck('id');
        $daftarPeriode = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();

        // Filter ruang hanya boleh ruang dalam cakupan akun
        $ruangId = (int) $request->query('ruang');
        $ruangId = $daftarRuang->contains('id', $ruangId) ? $ruangId : 0;

        // Periode menyaring catatan realisasi, bukan daftar mahasiswa
        $periodeId = (int) $request->query('periode');
        $periodeId = $daftarPeriode->contains('id', $periodeId) ? $periodeId : 0;

        $status = in_array($request->query('status'), self::STATUS_FILTER, true)
            ? $request->query('status')
            : 'semua';

        $q = mb_strtolower(trim(mb_substr((string) $request->query('q', ''), 0, 50)));

        // Tampilkan data lama (tanpa pengajuan) hanya bila diminta
        $tampilLama = $request->boolean('lama');

        $ruangTerpilih = $ruangId > 0 ? $ruangId : null;

        // ===== Sumber daftar: mahasiswa dengan pengajuan DITERIMA =====
        $pengajuanDiterima = PengajuanKompen::with(['mahasiswa.kelas.prodi', 'ruang'])
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangTerpilih, fn ($qr) => $qr->where('ruang_id', $ruangTerpilih))
            ->where('status', PengajuanKompen::DITERIMA)
            ->whereHas('mahasiswa', fn ($m) => $m
                ->when($q !== '', fn ($mq) => $mq->where(fn ($x) => $x
                    ->where('nama_mahasiswa', 'like', "%{$q}%")
                    ->orWhere('nim', 'like', "%{$q}%"))))
            ->orderByDesc('diproses_pada')
            ->orderByDesc('id')
            ->get();

        $ring = KompenHitung::ringkasanBanyak(
            $pengajuanDiterima->pluck('mahasiswa_id')->unique()->values()->all()
        );

        // Jam yang sudah tercatat di ruang ini, per mahasiswa (hanya dari pengajuan sesi ini)
        $jamPerMahasiswa = $this->jamPerMahasiswa(
            $pengajuanDiterima->pluck('mahasiswa_id')->unique()->all(),
            $ruangIds->all(),
            $ruangTerpilih
        );

        $semua = $pengajuanDiterima
            ->map(function (PengajuanKompen $p) use ($ring, $jamPerMahasiswa) {
                $m = $p->mahasiswa;
                $r = $ring[$p->mahasiswa_id] ?? [
                    'wajib' => 0, 'terlaksana' => 0, 'sisa' => 0, 'status' => 'tidak_ada', 'label' => '-',
                ];

                return [
                    'mahasiswa_id' => (int) $p->mahasiswa_id,
                    'pengajuan_id' => (int) $p->id,
                    'ruang_id'     => (int) $p->ruang_id,
                    'nim'          => $m?->nim,
                    'nama'         => $m?->nama_mahasiswa,
                    'kelas'        => $m?->kelas?->label ?? '-',
                    'ruang'        => $p->ruang?->nama_ruang,
                    'diterima'     => $p->diproses_pada,
                    'jam_ruang'    => $jamPerMahasiswa[$p->mahasiswa_id] ?? 0,
                    'terlaksana'   => $r['terlaksana'],
                    'wajib'        => $r['wajib'],
                    'sisa'         => $r['sisa'],
                    'status'       => $r['status'],
                    'label'        => $r['label'],
                    'lama'         => false,
                ];
            })
            ->unique('mahasiswa_id')
            ->sortBy('nama')
            ->values();

        $disaring = $status === 'semua' ? $semua : $semua->where('status', $status)->values();
        $totalMahasiswa = $semua->count();

        // ===== Data lama: realisasi tanpa pengajuan diterima =====
        $lama = $this->dataLama($ruangIds->all(), $ruangTerpilih, $q, $status);
        $jumlahLama = $lama->count();

        if ($tampilLama) {
            $disaring = $disaring->concat($lama)->sortBy('nama')->values();
        }

        // Pagination manual atas koleksi
        $halaman = max(1, LengthAwarePaginator::resolveCurrentPage());
        $daftar = (new LengthAwarePaginator(
            $disaring->forPage($halaman, self::PER_HALAMAN)->values(),
            $disaring->count(),
            self::PER_HALAMAN,
            $halaman,
            ['path' => $request->url()]
        ))->withQueryString();

        // ===== Realisasi terbaru (dikelompokkan per kelompok_id) =====
        $baris = Kompen::query()
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangTerpilih, fn ($qr) => $qr->where('ruang_id', $ruangTerpilih))
            ->when($periodeId, fn ($qr) => $qr->whereHas('jumlahKompen', fn ($j) => $j->where('periode_id', $periodeId)))
            ->with(['mahasiswa.kelas.prodi', 'ruang'])
            ->orderByDesc('tgl_kompen')->orderByDesc('id')
            ->get();

        $realisasi = $this->kelompokkanRealisasi($baris);

        return view('pengawas.diawasi.index', [
            'daftarRuang'    => $daftarRuang,
            'daftarPeriode'  => $daftarPeriode,
            'ruangId'        => $ruangId,
            'periodeId'      => $periodeId,
            'status'         => $status,
            'q'              => $request->query('q', ''),
            'daftar'         => $daftar,
            'totalMahasiswa' => $totalMahasiswa,
            'jumlahLama'     => $jumlahLama,
            'tampilLama'     => $tampilLama,
            'totalJam'       => (int) $baris->filter(fn ($k) => $k->status === 'selesai' && $k->divalidasi_pada !== null)
                ->sum('jumlah_jam_pelaksanaan'),
            'realisasi'      => $realisasi,
            'urlCari'        => route('pengawas.pengawasan.mahasiswa'),
            'urlCatat'       => route('pengawas.realisasi.catat'),
        ]);
    }

    /**
     * Pencarian untuk popup Catat Jam: hanya pengajuan yang sudah DITERIMA
     * di ruang yang dipegang, minimal 3 karakter, sisa jam > 0, maksimal 10 hasil.
     */
    public function cariMahasiswa(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 3) {
            return response()->json(['hasil' => [], 'pesan' => 'Ketik minimal 3 karakter.']);
        }

        $ruangIds = CakupanRuang::ruang($request->user())->pluck('id');

        $kandidat = PengajuanKompen::with(['mahasiswa.kelas.prodi', 'ruang', 'sesi'])
            ->whereIn('ruang_id', $ruangIds)
            ->where('status', PengajuanKompen::DITERIMA)
            ->whereHas('mahasiswa', fn ($m) => $m
                ->where('nama_mahasiswa', 'like', "%{$q}%")
                ->orWhere('nim', 'like', "%{$q}%"))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $ring = KompenHitung::ringkasanBanyak(
            $kandidat->pluck('mahasiswa_id')->unique()->values()->all()
        );

        $hasil = $kandidat
            ->map(fn (PengajuanKompen $p) => [
                'pengajuan_id' => $p->id,
                'mahasiswa_id' => $p->mahasiswa_id,
                'ruang_id'     => $p->ruang_id,
                'nim'          => $p->mahasiswa?->nim,
                'nama'         => $p->mahasiswa?->nama_mahasiswa,
                'kelas'        => $p->mahasiswa?->kelas?->label ?? '-',
                'ruang'        => $p->ruang?->nama_ruang ?? '-',
                'sesi'         => $p->sesi?->dibuka_pada?->format('d/m/Y H:i'),
                'wajib'        => $ring[$p->mahasiswa_id]['wajib'] ?? 0,
                'terlaksana'   => $ring[$p->mahasiswa_id]['terlaksana'] ?? 0,
                'sisa'         => $ring[$p->mahasiswa_id]['sisa'] ?? 0,
                'status'       => $ring[$p->mahasiswa_id]['status'] ?? 'tidak_ada',
                'label'        => $ring[$p->mahasiswa_id]['label'] ?? '-',
            ])
            ->filter(fn ($p) => $p['sisa'] > 0)
            ->take(10)
            ->values();

        return response()->json([
            'hasil' => $hasil,
            'pesan' => $hasil->isEmpty() ? 'Tidak ada pengajuan diterima dengan sisa jam.' : null,
        ]);
    }

    /** Total jam tercatat di ruang ini per mahasiswa, satu query agregat. */
    private function jamPerMahasiswa(array $mahasiswaIds, array $ruangIds, ?int $ruangId): array
    {
        if (empty($mahasiswaIds)) {
            return [];
        }

        return Kompen::tervalidasi()
            ->whereIn('mahasiswa_id', $mahasiswaIds)
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->selectRaw('mahasiswa_id, SUM(jumlah_jam_pelaksanaan) AS jam')
            ->groupBy('mahasiswa_id')
            ->pluck('jam', 'mahasiswa_id')
            ->map(fn ($jam) => (int) $jam)
            ->all();
    }

    /**
     * Mahasiswa yang punya realisasi TANPA pengajuan diterima.
     * Ini data historis (sebelum fitur pengajuan ada) dan hanya tampil bila diminta.
     */
    private function dataLama(array $ruangIds, ?int $ruangId, string $q, string $status)
    {
        // Pengajuan yang sudah selesai tetap dihitung sebagai peserta sah,
        // supaya realisasinya tidak salah masuk kategori "data lama".
        $diterima = PengajuanKompen::whereIn('ruang_id', $ruangIds)
            ->whereIn('status', [PengajuanKompen::DITERIMA, PengajuanKompen::SELESAI])
            ->distinct()->pluck('mahasiswa_id')->all();

        $barisLama = Kompen::with(['mahasiswa.kelas.prodi', 'ruang'])
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->when(!empty($diterima), fn ($qr) => $qr->whereNotIn('mahasiswa_id', $diterima))
            ->whereNotNull('mahasiswa_id')
            ->orderByDesc('tgl_kompen')
            ->get()
            ->groupBy('mahasiswa_id');

        if ($barisLama->isEmpty()) {
            return collect();
        }

        $ring = KompenHitung::ringkasanBanyak($barisLama->keys()->all());

        return $barisLama->map(function ($rows, $mid) use ($ring) {
            $m = $rows->first()->mahasiswa;
            $r = $ring[$mid] ?? [
                'wajib' => 0, 'terlaksana' => 0, 'sisa' => 0, 'status' => 'tidak_ada', 'label' => '-',
            ];

            return [
                'mahasiswa_id' => (int) $mid,
                'nim'          => $m?->nim,
                'nama'         => $m?->nama_mahasiswa,
                'kelas'        => $m?->kelas?->label ?? '-',
                'ruang'        => $rows->first()->ruang?->nama_ruang,
                'diterima'     => null,
                'jam_ruang'    => (int) $rows->sum('jumlah_jam_pelaksanaan'),
                'terlaksana'   => $r['terlaksana'],
                'wajib'        => $r['wajib'],
                'sisa'         => $r['sisa'],
                'status'       => $r['status'],
                'label'        => $r['label'],
                'lama'         => true,
            ];
        })
            ->filter(fn ($m) => $q === '' || str_contains(mb_strtolower($m['nama'] . ' ' . $m['nim']), $q))
            ->filter(fn ($m) => $status === 'semua' || $m['status'] === $status)
            ->values();
    }

    /**
     * Kelompokkan baris realisasi per kelompok_id. Baris lama tanpa kelompok_id
     * dibungkus per baris agar tetap bisa ditampilkan (tetapi tidak bisa diubah/dihapus,
     * karena buktinya tidak ada).
     */
    private function kelompokkanRealisasi($baris)
    {
        return $baris
            ->groupBy(fn (Kompen $k) => $k->kelompok_id ?: 'baris-' . $k->id)
            ->map(function ($rows, $id) {
                $pertama = $rows->first();
                $lama = $pertama->kelompok_id === null;
                $bukti = $lama
                    ? collect()
                    : KompenBukti::where('kelompok_id', $id)->orderBy('id')->get();

                return [
                    'kelompok'   => $id,
                    'tanggal'    => $pertama->tgl_kompen?->locale('id')->translatedFormat('j M Y'),
                    'tanggal_iso' => $pertama->tgl_kompen?->toDateString(),
                    'nama'       => $pertama->mahasiswa?->nama_mahasiswa,
                    'nim'        => $pertama->mahasiswa?->nim,
                    'ruang'      => $pertama->ruang?->nama_ruang,
                    'ruang_id'   => $pertama->ruang_id,
                    'mahasiswa_id' => $pertama->mahasiswa_id,
                    'pengajuan_id' => $pertama->pengajuan_id,
                    'jam'        => (int) $rows->sum('jumlah_jam_pelaksanaan'),
                    'mulai'      => $pertama->jam_mulai ? substr($pertama->jam_mulai, 0, 5) : '',
                    'selesai'    => $pertama->jam_selesai ? substr($pertama->jam_selesai, 0, 5) : '',
                    'kegiatan'   => $pertama->kegiatan,
                    'bukti'      => $bukti,
                    'lama'       => $lama,
                ];
            })
            ->take(25)
            ->values();
    }
}
