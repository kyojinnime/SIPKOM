<?php

namespace App\Http\Controllers\Kompen;

use App\Http\Controllers\Controller;
use App\Models\JumlahKompen;
use App\Models\LogAktivitas;
use App\Models\PengajuanKompen;
use App\Models\Periode;
use App\Services\CakupanKompen;
use App\Services\KompenHitung;
use App\Services\Rekap\PemantauanXlsx;
use App\Services\UkuranHalaman;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    private const LABEL_STATUS = [
        'belum_mulai' => 'Belum Mulai',
        'berjalan' => 'Berjalan',
        'selesai' => 'Selesai',
    ];

    public function index(Request $request): View
    {
        $data = $this->susun($request);

        // Pagination manual atas koleksi yang sudah disaring
        $perHalaman = UkuranHalaman::dari($request->query('per_page'));
        $halaman = max(1, LengthAwarePaginator::resolveCurrentPage());
        $daftar = (new LengthAwarePaginator(
            $data['disaring']->forPage($halaman, $perHalaman)->values(),
            $data['disaring']->count(),
            $perHalaman,
            $halaman,
            ['path' => $request->url()]
        ))->withQueryString();

        return view('kompen.pemantauan', [
            'admin' => $data['admin'],
            'daftarPeriode' => $data['daftarPeriode'],
            'periodeId' => $data['periodeId'],
            'status' => $data['status'],
            'q' => $data['q'],
            'hitung' => $data['hitung'],
            'daftar' => $daftar,
            'perHalaman' => $perHalaman,
            'ukuranHalaman' => UkuranHalaman::PILIHAN,
            'totalTampil' => $data['disaring']->count(),
            'pengajuanTerbaru' => $data['pengajuanTerbaru'],
        ]);
    }

    /** Unduh Excel pemantauan, mengikuti periode, status, dan pencarian yang aktif. */
    public function ekspor(Request $request, PemantauanXlsx $xlsx): StreamedResponse|RedirectResponse
    {
        $hasil = $this->siapkanEkspor($request);
        if ($hasil instanceof RedirectResponse) {
            return $hasil;
        }

        $buku = $xlsx->buat(
            $hasil['baris'],
            'SEMESTER '.mb_strtoupper($hasil['periode']->semester).' '.$hasil['periode']->tahunMulai(),
            $hasil['keterangan'],
            now()->locale('id')->translatedFormat('j F Y, H:i')
        );

        LogAktivitas::catat('unduh_pemantauan', null, null, [
            'periode' => $hasil['periode']->id,
            'status' => $hasil['status'],
            'cari' => $hasil['q'],
            'baris' => count($hasil['baris']),
        ]);

        $namaFile = Str::slug("pemantauan kompensasi {$hasil['periode']->semester} {$hasil['periode']->tahunMulai()}").'.xlsx';

        return response()->streamDownload(function () use ($buku) {
            (new Xlsx($buku))->save('php://output');
            $buku->disconnectWorksheets();
        }, $namaFile, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Pratinjau Excel pemantauan: tabel HTML dengan baris yang sama dengan berkasnya. */
    public function pratinjau(Request $request): View|RedirectResponse
    {
        $hasil = $this->siapkanEkspor($request);
        if ($hasil instanceof RedirectResponse) {
            return $hasil;
        }

        return view('kompen.pratinjau-pemantauan', [
            'periode' => $hasil['periode'],
            'baris' => $hasil['baris'],
            'keterangan' => $hasil['keterangan'],
            'kop' => (array) config('sipkom.kop', []),
            'unduhUrl' => route('kompen.pemantauan.ekspor', $request->query()),
        ]);
    }

    /**
     * Data siap tulis untuk ekspor Excel dan pratinjaunya.
     * Dipakai dua-duanya agar isi berkas dan pratinjau selalu sama.
     *
     * @return array|\\Illuminate\\Http\\RedirectResponse
     */
    private function siapkanEkspor(Request $request): array|RedirectResponse
    {
        $data = $this->susun($request);
        $periode = $data['daftarPeriode']->firstWhere('id', $data['periodeId']);

        if ($periode === null) {
            return redirect()->route('kompen.pemantauan')->withErrors(['pemantauan' => 'Pilih periode terlebih dahulu.']);
        }

        $baris = $data['disaring']->map(fn ($m) => [
            'nim' => $m['nim'],
            'nama' => $m['nama'],
            'kelas' => $m['kelas'],
            'wajib' => $m['wajib'],
            'terlaksana' => $m['terlaksana'],
            'sisa' => $m['sisa'],
            'status' => $m['label'],
            'pengajuan' => $m['pengajuan'] > 0
                ? $m['pengajuan'].' aktif'.($m['pengajuan_menunggu'] > 0 ? ' ('.$m['pengajuan_menunggu'].' menunggu)' : '')
                : '-',
        ])->values()->all();

        if (empty($baris)) {
            return redirect()
                ->route('kompen.pemantauan', array_filter([
                    'periode' => $data['periodeId'],
                    'status' => $data['status'] !== 'semua' ? $data['status'] : null,
                    'q' => $data['q'] !== '' ? $data['q'] : null,
                ]))
                ->withErrors(['pemantauan' => 'Tidak ada mahasiswa pada filter ini.']);
        }

        $keterangan = 'PERIODE: '.ucfirst($periode->semester).' '.$periode->tahun_ajaran;
        if ($data['status'] !== 'semua') {
            $keterangan .= ' | STATUS: '.(self::LABEL_STATUS[$data['status']] ?? $data['status']);
        }
        if ($data['q'] !== '') {
            $keterangan .= ' | PENCARIAN: '.$data['q'];
        }

        return [
            'periode' => $periode,
            'baris' => $baris,
            'keterangan' => $keterangan,
            'status' => $data['status'],
            'q' => $data['q'],
        ];
    }

    /**
     * Menyusun semua data pemantauan sesuai filter.
     * Dipakai halaman daftar dan unduhan Excel agar angkanya selalu sama.
     */
    private function susun(Request $request): array
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $user = $request->user();
        $admin = CakupanKompen::semua($user);

        $daftarPeriode = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();

        // Tanpa pilihan: pakai periode aktif (atau periode terbaru)
        $periodeId = (int) $request->query('periode');
        if (! $daftarPeriode->contains('id', $periodeId)) {
            $periodeId = Periode::yangAktif()?->id ?? $daftarPeriode->first()?->id;
        }

        $status = in_array($request->query('status'), self::STATUS_FILTER, true)
            ? $request->query('status')
            : 'semua';

        // Simpan teks asli untuk kotak pencarian; versi huruf kecil dipakai mencocokkan
        $qAsli = trim(mb_substr((string) $request->query('q', ''), 0, 50));
        $q = mb_strtolower($qAsli);

        // ===== Daftar mahasiswa perwalian pada periode ini =====
        $pengajuans = PengajuanKompen::aktif()
            ->whereIn('mahasiswa_id', CakupanKompen::mahasiswa($user, $periodeId)->select('mahasiswa.id'))
            ->with('ruang')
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
            ->map(function ($rows, $mid) use ($ring, $pengajuanPerMahasiswa) {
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
                    'kelas' => $m->kelas?->label ?? '-',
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
        $disaring = $semua
            ->when($q !== '', fn ($c) => $c->filter(fn ($m) => str_contains($m['cari'], $q)))
            ->when($status !== 'semua', fn ($c) => $c->where('status', $status))
            ->values();

        return [
            'admin' => $admin,
            'daftarPeriode' => $daftarPeriode,
            'periodeId' => $periodeId,
            'status' => $status,
            'q' => $qAsli,
            'hitung' => $hitung,
            'disaring' => $disaring,
            'pengajuanTerbaru' => $pengajuans->sortByDesc('id')->take(10)->values(),
        ];
    }
}
