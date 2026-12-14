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
 * Daftar mahasiswa bersumber dari PENGAJUAN yang diterima di ruang yang dipegang.
 * Pengajuan yang sudah selesai tetap ditampilkan supaya riwayat ruang tidak
 * menghilang begitu kompensasi mahasiswa ditutup.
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
        $ruangAktif = $daftarRuang->where('aktif', true)->values();
        $daftarPeriode = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();

        // Filter ruang hanya boleh ruang dalam cakupan akun.
        // Array (mis. ?ruang[]) diperlakukan sebagai tidak memilih ruang.
        $ruangMentah = $request->query('ruang');
        $ruangId = is_scalar($ruangMentah) ? (int) $ruangMentah : 0;
        $ruangId = $daftarRuang->contains('id', $ruangId) ? $ruangId : 0;

        // Periode menyaring jam tercatat dan riwayat, bukan daftar mahasiswa.
        $periodeMentah = $request->query('periode');
        $periodeId = is_scalar($periodeMentah) ? (int) $periodeMentah : 0;
        $periodeId = $daftarPeriode->contains('id', $periodeId) ? $periodeId : 0;
        // Label kelas mengikuti periode yang dipilih, bukan selalu periode aktif
        $periode = $daftarPeriode->firstWhere('id', $periodeId) ?? Periode::yangAktif();

        $statusMentah = $request->query('status');
        $status = in_array($statusMentah, self::STATUS_FILTER, true)
            ? $statusMentah
            : 'semua';

        $qMentah = $request->query('q');
        $q = is_string($qMentah) ? mb_strtolower(trim(mb_substr($qMentah, 0, 50))) : '';

        // Tampilkan data lama (tanpa pengajuan) hanya bila diminta
        $tampilLama = $request->boolean('lama');

        $ruangTerpilih = $ruangId > 0 ? $ruangId : null;

        // ===== Sumber daftar: pengajuan diterima + yang sudah selesai =====
        $pengajuan = PengajuanKompen::with(['mahasiswa.kelas.prodi', 'ruang'])
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangTerpilih, fn ($qr) => $qr->where('ruang_id', $ruangTerpilih))
            ->whereIn('status', [PengajuanKompen::DITERIMA, PengajuanKompen::SELESAI])
            ->whereHas('mahasiswa', fn ($m) => $m
                ->when($q !== '', fn ($mq) => $mq->where(fn ($x) => $x
                    ->where('nama_mahasiswa', 'like', "%{$q}%")
                    ->orWhere('nim', 'like', "%{$q}%"))))
            ->orderByDesc('diproses_pada')
            ->orderByDesc('id')
            ->get();

        $ring = KompenHitung::ringkasanBanyak(
            $pengajuan->pluck('mahasiswa_id')->unique()->values()->all()
        );

        // Jam yang sudah tercatat di ruang ini, per mahasiswa (hanya dari pengajuan sesi ini)
        $jamPerMahasiswa = $this->jamPerMahasiswa(
            $pengajuan->pluck('mahasiswa_id')->unique()->all(),
            $ruangIds->all(),
            $ruangTerpilih
        );

        $semua = $pengajuan
            ->map(function (PengajuanKompen $p) use ($ring, $jamPerMahasiswa, $periode) {
                $m = $p->mahasiswa;
                $r = $ring[$p->mahasiswa_id] ?? [
                    'wajib' => 0, 'terlaksana' => 0, 'sisa' => 0, 'status' => 'tidak_ada', 'label' => '-',
                ];

                return [
                    'mahasiswa_id'     => (int) $p->mahasiswa_id,
                    'pengajuan_id'     => (int) $p->id,
                    'pengajuan_status' => $p->status,
                    'bisa_selesai'     => $p->status === PengajuanKompen::DITERIMA,
                    'selesai_pada'     => $p->selesai_pada,
                    'ruang_id'         => (int) $p->ruang_id,
                    'nim'              => $m?->nim,
                    'nama'             => $m?->nama_mahasiswa,
                    'kelas'            => $m?->kelas?->labelPada($periode) ?? '-',
                    'ruang'            => $p->ruang?->nama_ruang,
                    'diterima'         => $p->diproses_pada,
                    'jam_ruang'        => $jamPerMahasiswa[$p->mahasiswa_id] ?? 0,
                    'terlaksana'       => $r['terlaksana'],
                    'wajib'            => $r['wajib'],
                    'sisa'             => $r['sisa'],
                    'status'           => $r['status'],
                    'label'            => $r['label'],
                    'lama'             => false,
                ];
            })
            ->unique('mahasiswa_id')
            ->sortBy('nama')
            ->values();

        $disaring = $status === 'semua' ? $semua : $semua->where('status', $status)->values();

        // Ringkasan memakai total peserta di ruang terpilih, bukan hasil pencarian.
        // Dengan begitu angka tidak berubah menjadi 0 hanya karena kata kunci kosong.
        $totalMahasiswa = (int) PengajuanKompen::query()
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangTerpilih, fn ($qr) => $qr->where('ruang_id', $ruangTerpilih))
            ->whereIn('status', [PengajuanKompen::DITERIMA, PengajuanKompen::SELESAI])
            ->distinct()
            ->count('mahasiswa_id');

        // Periode tidak menyaring daftar mahasiswa, jadi tidak ikut menentukan
        // pesan "tidak ada yang cocok" pada panel mahasiswa.
        $adaFilter = $ruangId > 0 || $status !== 'semua' || $q !== '';

        // ===== Data lama: realisasi tanpa pengajuan diterima =====
        // Hitungannya memakai satu query ringan; daftar penuh baru dimuat bila diminta.
        $jumlahLama = $this->jumlahDataLama($ruangIds->all(), $ruangTerpilih);

        if ($tampilLama) {
            $disaring = $disaring
                ->concat($this->dataLama($ruangIds->all(), $ruangTerpilih, $q, $status, $periode))
                ->sortBy('nama')
                ->values();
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

        // ===== Ringkasan jam + realisasi terbaru =====
        // Total dihitung dengan agregat, bukan dari baris yang hanya 25 kelompok terakhir.
        $totalJam = (int) Kompen::tervalidasi()
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangTerpilih, fn ($qr) => $qr->where('ruang_id', $ruangTerpilih))
            ->when($periodeId, fn ($qr) => $qr->whereHas('jumlahKompen', fn ($j) => $j->where('periode_id', $periodeId)))
            ->sum('jumlah_jam_pelaksanaan');

        $realisasi = $this->realisasiTerbaru($ruangIds->all(), $ruangTerpilih, $periodeId);

        return view('pengawas.diawasi.index', [
            'daftarRuang'    => $daftarRuang,
            'ruangAktif'     => $ruangAktif,
            'daftarPeriode'  => $daftarPeriode,
            'ruangId'        => $ruangId,
            'periodeId'      => $periodeId,
            'status'         => $status,
            // Kembalikan teks asli (bukan versi lowercase) dan jangan pernah
            // mengirim array ke atribut value. Query SQL memakai $q di atas.
            'q'              => is_string($qMentah) ? trim(mb_substr($qMentah, 0, 50)) : '',
            'daftar'         => $daftar,
            'totalMahasiswa' => $totalMahasiswa,
            'adaFilter'      => $adaFilter,
            'jumlahLama'     => $jumlahLama,
            'tampilLama'     => $tampilLama,
            'totalJam'       => $totalJam,
            'ruangDibuka'    => $daftarRuang->where('aktif', true)->where('status_tersedia', true)->count(),
            'realisasi'      => $realisasi,
            'urlCari'        => route('pengawas.pengawasan.mahasiswa'),
            'urlCatat'       => route('pengawas.realisasi.catat'),
        ]);
    }

    /**
     * Pencarian untuk popup Catat Jam: hanya pengajuan yang sudah DITERIMA
     * di ruang aktif yang dipegang, minimal 3 karakter, sisa jam > 0, maksimal 10 hasil.
     */
    public function cariMahasiswa(Request $request): JsonResponse
    {
        $qMentah = $request->query('q');
        $q = is_string($qMentah) ? mb_substr(trim($qMentah), 0, 50) : '';

        if (mb_strlen($q) < 3) {
            return response()->json(['hasil' => [], 'pesan' => 'Ketik minimal 3 karakter.']);
        }

        // Ruang nonaktif tidak menerima jam baru; riwayat lama tetap bisa dikoreksi.
        $ruangIds = CakupanRuang::ruang($request->user())->where('aktif', true)->pluck('id');

        $kandidat = PengajuanKompen::with(['mahasiswa.kelas.prodi', 'ruang', 'sesi'])
            ->whereIn('ruang_id', $ruangIds)
            ->where('status', PengajuanKompen::DITERIMA)
            ->whereHas('mahasiswa', fn ($m) => $m
                ->where(fn ($cari) => $cari
                    ->where('nama_mahasiswa', 'like', "%{$q}%")
                    ->orWhere('nim', 'like', "%{$q}%")))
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
            ->unique('mahasiswa_id')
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
     * Jumlah mahasiswa yang hanya punya realisasi lama (tanpa pengajuan).
     * Satu query hitung, tanpa memuat baris maupun ringkasan jam.
     */
    private function jumlahDataLama(array $ruangIds, ?int $ruangId): int
    {
        $diterima = PengajuanKompen::query()
            ->select('mahasiswa_id')
            ->whereIn('ruang_id', $ruangIds)
            ->whereIn('status', [PengajuanKompen::DITERIMA, PengajuanKompen::SELESAI]);

        return Kompen::query()
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->whereNotNull('mahasiswa_id')
            ->whereNotIn('mahasiswa_id', $diterima)
            ->distinct()
            ->count('mahasiswa_id');
    }

    /**
     * Mahasiswa yang punya realisasi TANPA pengajuan diterima.
     * Ini data historis (sebelum fitur pengajuan ada) dan hanya tampil bila diminta.
     */
    private function dataLama(array $ruangIds, ?int $ruangId, string $q, string $status, ?Periode $periode = null)
    {
        // Pengajuan yang sudah selesai tetap dihitung sebagai peserta sah,
        // supaya realisasinya tidak salah masuk kategori "data lama".
        $diterima = PengajuanKompen::query()
            ->select('mahasiswa_id')
            ->whereIn('ruang_id', $ruangIds)
            ->whereIn('status', [PengajuanKompen::DITERIMA, PengajuanKompen::SELESAI]);

        $barisLama = Kompen::with(['mahasiswa.kelas.prodi', 'ruang'])
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->whereNotIn('mahasiswa_id', $diterima)
            ->whereNotNull('mahasiswa_id')
            ->when($q !== '', fn ($qr) => $qr->whereHas('mahasiswa', fn ($m) => $m
                ->where(fn ($cari) => $cari
                    ->where('nama_mahasiswa', 'like', "%{$q}%")
                    ->orWhere('nim', 'like', "%{$q}%"))))
            ->orderByDesc('tgl_kompen')
            ->get()
            ->groupBy('mahasiswa_id');

        if ($barisLama->isEmpty()) {
            return collect();
        }

        $ring = KompenHitung::ringkasanBanyak($barisLama->keys()->all());

        return $barisLama->map(function ($rows, $mid) use ($ring, $periode) {
            $m = $rows->first()->mahasiswa;
            $r = $ring[$mid] ?? [
                'wajib' => 0, 'terlaksana' => 0, 'sisa' => 0, 'status' => 'tidak_ada', 'label' => '-',
            ];

            return [
                'mahasiswa_id'     => (int) $mid,
                'pengajuan_id'     => null,
                'pengajuan_status' => null,
                'bisa_selesai'     => false,
                'selesai_pada'     => null,
                'ruang_id'         => $rows->first()->ruang_id,
                'nim'              => $m?->nim,
                'nama'             => $m?->nama_mahasiswa,
                'kelas'            => $m?->kelas?->labelPada($periode) ?? '-',
                'ruang'            => $rows->first()->ruang?->nama_ruang,
                'diterima'         => null,
                'jam_ruang'        => (int) $rows->sum('jumlah_jam_pelaksanaan'),
                'terlaksana'       => $r['terlaksana'],
                'wajib'            => $r['wajib'],
                'sisa'             => $r['sisa'],
                'status'           => $r['status'],
                'label'            => $r['label'],
                'lama'             => true,
            ];
        })
            ->filter(fn ($m) => $status === 'semua' || $m['status'] === $status)
            ->values();
    }

    /**
     * 25 kelompok realisasi terbaru (atau baris lama tanpa kelompok), tanpa
     * memuat seluruh tabel. Bukti diambil satu query untuk semua kelompok.
     */
    private function realisasiTerbaru(array $ruangIds, ?int $ruangId, int $periodeId)
    {
        $dasar = fn () => Kompen::query()
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->when($periodeId, fn ($qr) => $qr->whereHas('jumlahKompen', fn ($j) => $j->where('periode_id', $periodeId)));

        $kelompokIds = $dasar()
            ->whereNotNull('kelompok_id')
            ->select('kelompok_id')
            ->selectRaw('MAX(tgl_kompen) as tanggal_terakhir, MAX(id) as id_terakhir')
            ->groupBy('kelompok_id')
            ->orderByDesc('tanggal_terakhir')
            ->orderByDesc('id_terakhir')
            ->limit(self::PER_HALAMAN)
            ->pluck('kelompok_id');

        $baris = Kompen::with(['mahasiswa.kelas.prodi', 'ruang'])
            ->whereIn('kelompok_id', $kelompokIds)
            ->get();

        // Baris lama tanpa kelompok_id dibungkus per baris agar tetap tampil.
        $tanpaKelompok = $dasar()
            ->with(['mahasiswa.kelas.prodi', 'ruang'])
            ->whereNull('kelompok_id')
            ->orderByDesc('tgl_kompen')
            ->orderByDesc('id')
            ->limit(self::PER_HALAMAN)
            ->get();

        $baris = $baris
            ->concat($tanpaKelompok)
            ->sortByDesc('id')
            ->sortByDesc(fn (Kompen $k) => $k->tgl_kompen?->toDateString() ?? '')
            ->values();

        $bukti = KompenBukti::whereIn('kelompok_id', $kelompokIds)
            ->orderBy('id')
            ->get()
            ->groupBy('kelompok_id');

        return $this->kelompokkanRealisasi($baris, $bukti);
    }

    /**
     * Kelompokkan baris realisasi per kelompok_id. Baris lama tanpa kelompok_id
     * dibungkus per baris agar tetap bisa ditampilkan (tetapi tidak bisa diubah/dihapus,
     * karena buktinya tidak ada).
     */
    private function kelompokkanRealisasi($baris, $buktiPerKelompok)
    {
        return $baris
            ->groupBy(fn (Kompen $k) => $k->kelompok_id ?: 'baris-' . $k->id)
            ->map(function ($rows, $id) use ($buktiPerKelompok) {
                $pertama = $rows->first();
                $lama = empty($pertama->kelompok_id);
                $bukti = $lama ? collect() : ($buktiPerKelompok[$id] ?? collect());

                return [
                    'kelompok'     => $id,
                    'tanggal'      => $pertama->tgl_kompen?->locale('id')->translatedFormat('j M Y'),
                    'tanggal_iso'  => $pertama->tgl_kompen?->toDateString(),
                    'nama'         => $pertama->mahasiswa?->nama_mahasiswa,
                    'nim'          => $pertama->mahasiswa?->nim,
                    'ruang'        => $pertama->ruang?->nama_ruang,
                    'ruang_id'     => $pertama->ruang_id,
                    'mahasiswa_id' => $pertama->mahasiswa_id,
                    'pengajuan_id' => $pertama->pengajuan_id,
                    'jam'          => (int) $rows->sum('jumlah_jam_pelaksanaan'),
                    'mulai'        => $pertama->jam_mulai ? substr($pertama->jam_mulai, 0, 5) : '',
                    'selesai'      => $pertama->jam_selesai ? substr($pertama->jam_selesai, 0, 5) : '',
                    'kegiatan'     => $pertama->kegiatan,
                    'bukti'        => $bukti,
                    'lama'         => $lama,
                ];
            })
            ->take(self::PER_HALAMAN)
            ->values();
    }
}
