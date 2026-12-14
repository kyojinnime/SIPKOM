<?php

namespace App\Http\Controllers\Kompen;

use App\Http\Controllers\Controller;
use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\KompenSnapshot;
use App\Models\Periode;
use App\Models\RiwayatImpor;
use App\Models\User;
use App\Services\CakupanKompen;
use App\Services\KompenHitung;
use App\Services\Kompen\TampilanKumulatif;
use App\Services\SemesterHelper;
use App\Services\UkuranHalaman;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Halaman Data Kompen untuk dosen wali dan admin: ringkasan, filter, daftar mahasiswa. */
class DataKompenController extends Controller
{
    // Status yang boleh dipakai sebagai filter (status lain hanya tampil di "Semua")
    private const STATUS_FILTER = ['belum_mulai', 'berjalan', 'selesai'];

    // Nilai alamat untuk pilihan "Semua periode"
    private const SEMUA_PERIODE = 'semua';

    /** Daftar kompensasi. Cakupan data ditentukan CakupanKompen, bukan sekadar menu. */
    public function index(Request $request): View
    {
        // Hanya admin dan dosen wali; role lain mendapat 403
        Gate::authorize('viewAny', JumlahKompen::class);

        $user = $request->user();
        $admin = CakupanKompen::semua($user);

        // ===== BAGIAN 1: periode terpilih =====
        // Tanpa pilihan di alamat = periode aktif. periode=semua = semua periode ($periode bernilai null).
        $daftarPeriode = Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get();
        $semuaPeriode = $request->query('periode') === self::SEMUA_PERIODE;
        $periode = $semuaPeriode
            ? null
            : ($daftarPeriode->firstWhere('id', (int) $request->query('periode'))
                ?? Periode::yangAktif()
                ?? $daftarPeriode->first());
        $periodeId = $periode?->id;   // null = semua periode

        // Kondisi yang membuat halaman tidak bisa menampilkan data
        $pesanBlokir = null;
        if (! $admin && CakupanKompen::dosenWali($user) === null) {
            $pesanBlokir = 'Data dosen wali untuk akun Anda belum terdaftar. Hubungi admin.';
        } elseif ($daftarPeriode->isEmpty()) {
            $pesanBlokir = $admin
                ? 'Belum ada periode. Buat periode di menu Kelola Data, Periode.'
                : 'Belum ada periode. Hubungi admin.';
        }
        if ($pesanBlokir) {
            return view('kompen.index', ['pesanBlokir' => $pesanBlokir, 'admin' => $admin]);
        }

        // ===== Rekap PDF periode lama =====
        // Rekap sengaja tidak membuat jumlah_kompen. Bila periode ini hanya punya snapshot
        // rekap, tampilkan halaman baca khusus, bukan "Belum ada data".
        $modeTampilan = $request->query('tampilan') === 'rekap' ? 'rekap' : 'aktif';
        $adaLedger = false;
        $adaRekap = false;

        if ($periodeId !== null && $periode !== null) {
            $adaLedger = JumlahKompen::query()
                ->where('periode_id', $periodeId)
                ->whereIn('mahasiswa_id', CakupanKompen::mahasiswa($user, $periodeId)->select('mahasiswa.id'))
                ->exists();

            $rekapBase = KompenSnapshot::query()
                ->where('periode_id', $periodeId)
                ->where('mode', 'rekap')
                ->when(! $admin, fn ($qr) => $qr->whereIn(
                    'kelas_id',
                    CakupanKompen::kelas($user, $periodeId)->select('kelas.id')
                ));

            $adaRekap = (clone $rekapBase)->exists();

            if ($adaRekap && ($modeTampilan === 'rekap' || ! $adaLedger)) {
                return $this->tampilRekap($request, $user, $admin, $periode, $daftarPeriode, $rekapBase, $adaLedger);
            }
        }

        // ===== BAGIAN 2: pilihan filter (hanya yang ada isinya) =====
        // Kelas dalam cakupan akun yang punya mahasiswa berjam wajib (pada periode terpilih, atau periode mana pun)
        $daftarKelas = CakupanKompen::kelas($user, $periodeId)
            ->whereHas('mahasiswa.jumlahKompen', fn ($q) => $q
                ->when($periodeId, fn ($w) => $w->where('periode_id', $periodeId)))
            ->with('prodi')
            ->orderByDesc('angkatan')->orderBy('nama_kelas')
            ->get()
            ->mapWithKeys(fn (Kelas $k) => [
                $k->id => $this->labelKelas($k, $periode)['kode'].' - '.($k->prodi->nama_prodi ?? '-'),
            ]);

        // Filter dosen wali hanya untuk admin
        $daftarDosen = $admin
            ? DosenWali::whereHas('penugasan', fn ($q) => $q
                ->when($periodeId, fn ($w) => $w->where('periode_id', $periodeId)))
                ->orderBy('nama_dosen')->pluck('nama_dosen', 'id')
            : collect();

        // Nilai filter dari alamat; yang tidak ada di pilihan dibuang
        $kelasId = (int) $request->query('kelas');
        $kelasId = $daftarKelas->has($kelasId) ? $kelasId : null;
        $dosenId = $admin ? (int) $request->query('dosen') : 0;
        $dosenId = $daftarDosen->has($dosenId) ? $dosenId : null;
        $statusAktif = in_array($request->query('status'), self::STATUS_FILTER, true) ? $request->query('status') : 'semua';
        $q = mb_strtolower(trim(mb_substr((string) $request->query('q', ''), 0, 50)));

        // ===== BAGIAN 3: ambil baris jam wajib dalam cakupan akun =====
        $baris = JumlahKompen::query()
            ->when($periodeId, fn ($qr) => $qr->where('periode_id', $periodeId))
            // Cakupan: dosen wali hanya kelas yang ditugaskan padanya; admin semua
            ->whereIn('mahasiswa_id', CakupanKompen::mahasiswa($user, $periodeId)->select('mahasiswa.id'))
            ->when($kelasId, fn ($qr) => $qr->whereHas('mahasiswa', fn ($m) => $m->where('kelas_id', $kelasId)))
            ->when($dosenId, fn ($qr) => $qr->whereHas('mahasiswa.kelas.penugasan', fn ($p) => $p
                ->where('dosen_wali_id', $dosenId)
                ->when($periodeId, fn ($w) => $w->where('periode_id', $periodeId))))
            // Hitung realisasi termasuk yang sudah dihapus: penghapusan kewajiban harus ditahan bila ada riwayat
            ->withCount(['kompen as kompen_count' => fn ($k) => $k->withTrashed()])
            ->with('mahasiswa.kelas.prodi')
            ->get();

        // Satu baris tampilan per mahasiswa (pada satu periode, tiap mahasiswa hanya punya satu baris)
        $perMahasiswa = $baris->groupBy('mahasiswa_id');

        // Jam wajib, terlaksana, sisa, dan status semua mahasiswa sekaligus (dua query, tanpa N+1)
        $ring = KompenHitung::ringkasanBanyak($perMahasiswa->keys()->all(), $periodeId);
        $tampilan = TampilanKumulatif::banyak($perMahasiswa->keys()->all(), $ring);
        $ambang = (int) config('sipkom.ambang_merah_jam', 64);

        // Susun item tampilan, urut NIM terkecil (bukan nama)
        $semua = $perMahasiswa
            ->map(fn (Collection $rows, $mid) => $this->bangunItem($rows, $ring[$mid], $tampilan[$mid], $periode, $ambang))
            ->sortBy('nim', SORT_NATURAL)->values();

        // ===== BAGIAN 4: kartu ringkasan (mengikuti periode, kelas, dan dosen; tidak ikut pencarian dan status) =====
        $kartu = ['berkompen' => 0, 'selesai' => 0, 'belum' => 0, 'sisa' => 0, 'besar' => 0];
        foreach ($semua as $i) {
            if (in_array($i['status'], ['belum_mulai', 'berjalan', 'selesai'], true)) {
                $kartu['berkompen']++;
                $kartu['sisa'] += $i['sisa'];
                $i['status'] === 'selesai' ? $kartu['selesai']++ : $kartu['belum']++;
            }
            $kartu['besar'] += $i['besar'] ? 1 : 0;
        }

        // ===== BAGIAN 5: pencarian, hitungan per status, filter status =====
        $disaring = $q === ''
            ? $semua
            : $semua->filter(fn ($i) => str_contains($i['cari'], $q))->values();

        $hitungStatus = $disaring->countBy('status');   // jumlah per status untuk lencana pil
        $tabel = $statusAktif === 'semua' ? $disaring : $disaring->where('status', $statusAktif)->values();

        // ===== BAGIAN 6: pagination manual atas koleksi =====
        $perHalaman = UkuranHalaman::dari($request->query('per_page'));
        $terakhir = max(1, (int) ceil($tabel->count() / $perHalaman));
        $halaman = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $terakhir);
        $daftar = (new LengthAwarePaginator(
            $tabel->forPage($halaman, $perHalaman)->values(),
            $tabel->count(), $perHalaman, $halaman,
            ['path' => $request->url()]
        ))->withQueryString();

        // Tombol ubah/batal/hapus hanya untuk baris yang boleh dikelola akun ini.
        // Diperiksa hanya untuk baris halaman ini (maks 25), bukan seluruh hasil filter.
        $daftar->setCollection($daftar->getCollection()->map(function (array $i) use ($perMahasiswa, $user) {
            $aktif = $perMahasiswa[$i['mahasiswa_id']]->whereNull('dibatalkan_pada');
            $satu = $aktif->count() === 1 ? $aktif->first() : null;

            if ($satu === null || ! Gate::forUser($user)->allows('update', $satu)) {
                $i['jumlah_id'] = null;
                $i['bisa_hapus'] = false;
                $i['hapus_id'] = null;
                $i['jam_min'] = 1;
            }

            return $i;
        }));

        // Pilihan mahasiswa untuk popup tambah kewajiban: seluruh mahasiswa dalam cakupan akun.
        // Cakupan periode tetap diperiksa lagi oleh TambahKewajibanRequest.
        $daftarMahasiswa = CakupanKompen::mahasiswa($user, null)
            ->with('kelas.prodi')
            ->orderBy('nama_mahasiswa')
            ->get();

        // Pilihan kelas untuk mahasiswa baru di popup yang sama (dosen wali: kelasnya sendiri)
        $daftarKelasKewajiban = CakupanKompen::kelas($user, $periodeId)
            ->with('prodi')
            ->orderByDesc('angkatan')->orderBy('nama_kelas')
            ->get()
            ->mapWithKeys(fn (Kelas $k) => [$k->id => $this->labelKelas($k, $periode)['kode'].' - '.($k->prodi->nama_prodi ?? '-')]);

        return view('kompen.index', [
            'pesanBlokir' => null,
            'daftarMahasiswa' => $daftarMahasiswa,
            'daftarKelasKewajiban' => $daftarKelasKewajiban,
            'admin' => $admin,
            'adaRekap' => $adaRekap,
            'periode' => $periode,            // null = semua periode
            'daftarPeriode' => $daftarPeriode,
            'daftarKelas' => $daftarKelas,
            'daftarDosen' => $daftarDosen,
            'kelasId' => $kelasId,
            'dosenId' => $dosenId,
            'statusAktif' => $statusAktif,
            'q' => trim((string) $request->query('q', '')),
            'kartu' => $kartu,
            'daftar' => $daftar,
            'perHalaman' => $perHalaman,
            'ukuranHalaman' => UkuranHalaman::PILIHAN,
            'totalPeriode' => $semua->count(),
            'hitungSemua' => $disaring->count(),
            'hitungStatus' => $hitungStatus,
            'adaFilter' => $kelasId || $dosenId || $q !== '' || $statusAktif !== 'semua',
        ]);
    }

    /**
     * Halaman baca rekap PDF periode lama. Read-only: tidak ada ubah/batal.
     * Satu baris per mahasiswa, memakai snapshot terbaru bila file diimpor lebih dari sekali.
     */
    private function tampilRekap(Request $request, User $user, bool $admin, Periode $periode,
                                  Collection $daftarPeriode, Builder $base, bool $adaLedger): View
    {
        $periodeId = (int) $periode->id;

        // Pilihan kelas memakai kelas historis pada snapshot, bukan kelas mahasiswa sekarang.
        $kelasIds = (clone $base)->whereNotNull('kelas_id')->select('kelas_id')->distinct()->pluck('kelas_id')->all();
        $daftarKelas = Kelas::with('prodi')->whereIn('id', $kelasIds)
            ->orderByDesc('angkatan')->orderBy('nama_kelas')->get()
            ->mapWithKeys(fn (Kelas $k) => [$k->id => $k->labelPada($periode)]);

        $kelasId = (int) $request->query('kelas');
        $kelasId = $daftarKelas->has($kelasId) ? $kelasId : null;

        // Tautan "Rekap terakhir" membawa import_id; hanya import rekap dalam cakupan yang diterima.
        $importId = (int) $request->query('import');
        $sumber = null;
        if ($importId > 0) {
            $sumber = RiwayatImpor::with('kelas.prodi')
                ->whereKey($importId)
                ->where('periode_id', $periodeId)
                ->where('mode', 'rekap')
                ->when(! $admin, fn ($qr) => $qr->whereIn(
                    'kelas_id',
                    CakupanKompen::kelas($user, $periodeId)->select('kelas.id')
                ))
                ->first();
            $importId = $sumber?->id ?? 0;
        }
        if ($sumber?->kelas_id && $daftarKelas->has((int) $sumber->kelas_id)) {
            $kelasId = (int) $sumber->kelas_id;
        }

        // Snapshot terbaru per mahasiswa; import yang lebih baru menang.
        $ids = (clone $base)
            ->when($kelasId, fn ($qr) => $qr->where('kelas_id', $kelasId))
            ->when($importId, fn ($qr) => $qr->where('import_id', $importId))
            ->selectRaw('MAX(id) as id')
            ->groupBy('mahasiswa_id')
            ->pluck('id')
            ->all();

        $rows = empty($ids) ? collect() : (clone $base)
            ->whereIn('id', $ids)
            ->with([
                'mahasiswa:id,nim,nama_mahasiswa',
                'kelas:id,nama_kelas,angkatan,prodi_id',
                'kelas.prodi:id,nama_prodi',
                'import:id,nama_berkas,created_at',
            ])
            ->get()
            ->sortBy(fn ($s) => $s->mahasiswa?->nim ?? '', SORT_NATURAL)
            ->values();

        $ringkas = [
            'mahasiswa' => $rows->count(),
            'kelas'     => $rows->pluck('kelas_id')->filter()->unique()->count(),
            'jam'       => (int) $rows->sum('pdf_total'),
            'terakhir'  => ($waktu = $rows->max('created_at')) ? \Illuminate\Support\Carbon::parse($waktu) : null,
        ];

        $q = mb_strtolower(trim(mb_substr((string) $request->query('q', ''), 0, 50)));
        $disaring = $q === ''
            ? $rows
            : $rows->filter(fn ($s) => str_contains(
                mb_strtolower(($s->mahasiswa?->nama_mahasiswa ?? '').' '.($s->mahasiswa?->nim ?? '')), $q
            ))->values();

        $perHalaman = UkuranHalaman::dari($request->query('per_page'));
        $terakhirHalaman = max(1, (int) ceil($disaring->count() / $perHalaman));
        $halaman = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $terakhirHalaman);
        $daftar = (new LengthAwarePaginator(
            $disaring->forPage($halaman, $perHalaman)->values(),
            $disaring->count(), $perHalaman, $halaman,
            ['path' => $request->url()]
        ))->withQueryString();

        return view('kompen.rekap', [
            'admin' => $admin,
            'periode' => $periode,
            'daftarPeriode' => $daftarPeriode,
            'daftarKelas' => $daftarKelas,
            'kelasId' => $kelasId,
            'q' => trim(mb_substr((string) $request->query('q', ''), 0, 50)),
            'sumber' => $sumber,
            'ringkas' => $ringkas,
            'daftar' => $daftar,
            'perHalaman' => $perHalaman,
            'ukuranHalaman' => UkuranHalaman::PILIHAN,
            'adaLedger' => $adaLedger,
            'adaFilter' => $kelasId || $q !== '' || $sumber !== null,
        ]);
    }

    // =====================================================================
    // Alat bantu
    // =====================================================================

    /**
     * Satu baris tampilan untuk satu mahasiswa.
     * $periode terisi: jam wajib periode itu. $periode null (semua periode): jam wajib = total semua periode.
     */
    private function bangunItem(Collection $rows, array $r, array $tm, ?Periode $periode, int $ambang): array
    {
        $m = $rows->first()->mahasiswa;
        $aktif = $rows->whereNull('dibatalkan_pada');

        // Status filter tetap memakai kode lama; label bisa "Selesai tanpa form".
        $status = $aktif->isEmpty() ? KompenHitung::DIBATALKAN : $tm['status'];
        $statusFilter = $status === 'selesai_tanpa_form' ? KompenHitung::SELESAI : $status;
        $jamEdit = $aktif->count() === 1 ? (int) $aktif->first()->jumlah_jam : null;

        return [
            'nim' => $m->nim,
            'nama' => $m->nama_mahasiswa,
            'inisial' => mb_strtoupper(mb_substr($m->nama_mahasiswa, 0, 1)),
            'kelas' => $m->kelas ? $this->labelKelas($m->kelas, $periode) : ['kode' => '-', 'prodi' => null],
            'jam_wajib' => $tm['total'],              // angka utama: total kumulatif
            'jam_edit' => $jamEdit,                   // angka yang diedit: tambahan periode
            'tambahan' => $tm['tambahan'],
            'status_form' => $tm['status_form'],
            'ket' => $periode
                ? $rows->first()->keterangan
                : $rows->pluck('keterangan')->filter()->unique()->implode(', '),   // semua periode: gabungkan catatan
            'jumlah_periode' => $rows->count(),
            'mahasiswa_id' => $m->id,
            // Aksi ubah/batal butuh tepat satu kewajiban aktif agar tidak salah periode;
            // bila lebih dari satu, detail per periode ada di halaman detail mahasiswa.
            'jumlah_id' => $aktif->count() === 1 ? $aktif->first()->id : null,
            // Hapus manual hanya bila belum ada realisasi (termasuk yang di-soft-delete)
            'bisa_hapus' => $aktif->count() === 1
                && ! $aktif->first()->selesai_tanpa_form
                && (int) ($aktif->first()->kompen_count ?? 0) === 0,
            'hapus_id' => $aktif->count() === 1 ? $aktif->first()->id : null,
            'jam_min' => $aktif->count() === 1
                ? max(1, KompenHitung::hitungJamMinimum($r['terlaksana'], $r['wajib'], (int) $aktif->first()->jumlah_jam))
                : 1,
            'terlaksana' => $tm['terlaksana'],
            'terlaksana_ledger' => $r['terlaksana'],
            'wajib_total' => $tm['total'],
            'sisa' => $tm['sisa'],
            'persen' => $tm['persen'],
            'status' => $statusFilter,
            'label' => $tm['label'],
            // Tanda merah (F16): total kumulatif mencapai ambang
            'besar' => $tm['total'] >= $ambang,
            'cari' => mb_strtolower($m->nama_mahasiswa.' '.$m->nim),
        ];
    }

    /**
     * Kode kelas. Satu periode: semester + huruf, mis. "4C".
     * Semua periode: semester berubah tiap periode, jadi dipakai angkatan, mis. "Angkatan 2024 C".
     */
    private function labelKelas(Kelas $k, ?Periode $periode): array
    {
        $kode = $periode
            ? SemesterHelper::hitungTampil((int) $k->angkatan, $periode).$k->nama_kelas
            : 'Angkatan '.$k->angkatan.' '.$k->nama_kelas;

        return ['kode' => $kode, 'prodi' => $k->prodi->nama_prodi ?? null];
    }
}
