<?php

namespace App\Http\Controllers\Kompen;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kompen\UnggahImportRequest;
use App\Models\JumlahKompen;
use App\Models\Periode;
use App\Models\RiwayatImpor;
use App\Services\CakupanKompen;
use App\Services\Impor\ImportKompenService;
use App\Services\Impor\ImportValidator;
use App\Services\Impor\PdfSiakadParser;
use App\Services\Impor\PdfTidakValidException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Import PDF Laporan Evaluasi Perkuliahan oleh dosen wali dan admin. */
class ImportKompenController extends Controller
{
    /** Langkah 1: halaman unggah. */
    public function unggah(Request $request): View
    {
        // Hanya admin dan dosen wali (policy yang sama dengan halaman Data Kompen)
        Gate::authorize('viewAny', JumlahKompen::class);

        $user = $request->user();
        $admin = CakupanKompen::semua($user);
        $periodeAktif = Periode::yangAktif();

        // Pilihan periode: import aktif hanya periode aktif; admin juga melihat periode lama
        // untuk mode rekap. Periode yang lebih baru dari aktif tidak ditampilkan.
        $daftarPeriode = $admin
            ? Periode::orderByDesc('tahun_ajaran')->orderByDesc('semester')->get()
                ->filter(fn (Periode $p) => $periodeAktif === null || ! $p->lebihBaruDari($periodeAktif))
                ->values()
            : collect([$periodeAktif])->filter();

        // Kondisi yang membuat form tidak boleh tampil
        $pesanBlokir = null;
        if (! $admin && CakupanKompen::dosenWali($user) === null) {
            $pesanBlokir = 'Data dosen wali untuk akun Anda belum terdaftar. Hubungi admin.';
        } elseif ($daftarPeriode->isEmpty()) {
            $pesanBlokir = $admin
                ? 'Belum ada periode. Buat periode di menu Kelola Data, Periode.'
                : 'Belum ada periode aktif. Hubungi admin.';
        }

        $rekapTerakhir = $admin
            ? RiwayatImpor::with('periode', 'kelas', 'user')
                ->where('mode', 'rekap')
                ->latest('id')
                ->limit(10)
                ->get()
            : collect();

        return view('kompen.import.unggah', [
            'admin' => $admin,
            'daftarPeriode' => $daftarPeriode,
            'rekapTerakhir' => $rekapTerakhir,
            // Kosong = otomatis dari kode semester di file
            'periodeDipilih' => old('periode_id'),
            'pesanBlokir' => $pesanBlokir,
            'maksMb' => UnggahImportRequest::MAKS_MB,
        ]);
    }

    /**
     * Langkah 1 ke 2: validasi berkas, lalu baca PDF.
     * SEMENTARA: hasil bacaan hanya ditampilkan sebagai ringkasan. Diganti halaman pratinjau di Langkah 8.
     */
    /**
     * Langkah 1 ke 2: validasi berkas, baca PDF, periksa terhadap database,
     * simpan rencana di cache 30 menit, lalu buka halaman pratinjau.
     */
    public function pratinjau(UnggahImportRequest $request, PdfSiakadParser $parser, ImportValidator $validator): RedirectResponse
    {
        $user = $request->user();

        // Akun dosen wali tanpa data dosen wali tidak boleh mengimpor
        if (! CakupanKompen::semua($user) && CakupanKompen::dosenWali($user) === null) {
            return back()->withErrors(['berkas' => 'Data dosen wali untuk akun Anda belum terdaftar. Hubungi admin.']);
        }

        $berkas = $request->file('berkas');
        $hash = hash_file('sha256', $berkas->getRealPath());

        // Baca PDF; galat apa pun menjadi pesan ramah di bawah kolom berkas
        try {
            $hasil = $parser->parse($berkas->getRealPath());
        } catch (PdfTidakValidException $e) {
            return back()
                ->withInput($request->only('periode_id', 'mode'))
                ->withErrors(['berkas' => $e->getMessage()]);
        }

        // Pilihan periode: kosong = dibaca otomatis dari kode semester di file
        $mode = $request->validated('mode') ?? 'aktif';

        // Periode: pilihan manual, atau otomatis dari kode semester di footer file
        $periode = $request->validated('periode_id')
            ? Periode::find($request->validated('periode_id'))
            : Periode::dariKodeSiakad($hasil['meta']['id_semester']);

        if ($periode === null) {
            $kode = $hasil['meta']['id_semester'];

            return back()
                ->withInput($request->only('periode_id', 'mode'))
                ->withErrors(['periode_id' => $kode === null
                    ? 'Kode semester tidak terbaca dari file. Pilih periode secara manual.'
                    : "Periode untuk kode semester {$kode} belum ada di Data Master. Buat dulu atau pilih periode secara manual."]);
        }

        $aktif = Periode::yangAktif();

        if ($mode === 'rekap') {
            if (! CakupanKompen::semua($user)) {
                return back()->withInput($request->only('periode_id', 'mode'))
                    ->withErrors(['mode' => 'Mode rekap hanya dapat dijalankan admin.']);
            }
            if ($aktif === null || (int) $periode->id === (int) $aktif->id || $periode->lebihBaruDari($aktif)) {
                return back()->withInput($request->only('periode_id', 'mode'))
                    ->withErrors(['periode_id' => 'Rekap hanya untuk periode sebelum periode aktif (' . ($aktif?->label() ?? 'belum ada') . ').']);
            }
        } else {
            // Dosen wali hanya boleh mengimpor ke periode aktif
            if (! CakupanKompen::semua($user) && ! $periode->aktif) {
                return back()
                    ->withInput($request->only('periode_id', 'mode'))
                    ->withErrors(['periode_id' => "File ini untuk {$periode->label()}, bukan periode aktif. Hubungi admin bila data lama perlu diimpor."]);
            }

            // Import aktif tidak boleh untuk periode lama/baru selain periode aktif.
            if ($aktif === null || (int) $periode->id !== (int) $aktif->id) {
                return back()
                    ->withInput($request->only('periode_id', 'mode'))
                    ->withErrors(['periode_id' => 'Import aktif hanya untuk periode aktif (' . ($aktif?->label() ?? 'belum ada') . '). Pilih mode rekap untuk data lama.']);
            }
        }

        // File identik yang sudah pernah diterapkan sebagai data aktif di periode lain
        // tidak boleh dijadikan rekap periode ini.
        if ($mode === 'rekap' && ($bentrok = $this->rekapPeriodeBentrok($hash, $periode))) {
            return back()
                ->withInput($request->only('periode_id', 'mode'))
                ->withErrors(['berkas' => 'File identik sudah pernah diimpor sebagai data aktif untuk periode ' . ($bentrok->periode?->label() ?? '-') . '. Periksa kembali periode PDF sebelum menjadikannya rekap.']);
        }

        // Periksa terhadap database dan aturan bisnis; hasilnya "rencana" untuk pratinjau
        $rencana = $validator->analisis(
            $hasil, $periode, $user,
            $berkas->getClientOriginalName(),
            $hash,
            $mode
        );

        // Simpan di cache; kunci memuat id akun sehingga pratinjau tidak bisa dibuka akun lain
        // Simpan di cache; kunci memuat id akun sehingga pratinjau tidak bisa dibuka akun lain
        $token = Str::random(40);
        $kunci = $this->kunciCache($user->id, $token);
        Cache::put($kunci, $rencana, now()->addMinutes(30));

        // Baris yang punya checkbox saat pratinjau. Dipakai saat simpan agar baris yang tadinya
        // merah (tanpa checkbox) tidak dianggap sengaja dilewati bila sudah menjadi valid.
        $tersedia = [];
        foreach ($rencana['blok'] as $i => $b) {
            foreach ($b['baris'] as $j => $r) {
                if ($r['status'] !== 'merah') {
                    $tersedia[] = "{$i}:{$j}";
                }
            }
        }

        // Data mentah hasil baca PDF ikut disimpan: saat Simpan ditekan, pemeriksaan diulang
        // terhadap database terbaru memakai data ini
        Cache::put($kunci.':data', [
            'hasil' => $hasil,
            'periode_id' => $periode->id,
            'mode' => $mode,
            'nama_berkas' => $rencana['nama_berkas'],
            'hash' => $rencana['hash'],
            'pilih_tersedia' => $tersedia,
        ], now()->addMinutes(30));

        return redirect()->route('kompen.import.lihat', $token);
    }

    /** Langkah 2: tampilkan pratinjau dari cache. */
    public function lihat(Request $request, string $token): View|RedirectResponse
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $rencana = Cache::get($this->kunciCache($request->user()->id, $token));

        // Kedaluwarsa, token salah, atau milik akun lain: kembali ke halaman unggah dengan pesan ramah
        if ($rencana === null) {
            return redirect()->route('kompen.import')
                ->withErrors(['berkas' => 'Pratinjau sudah kedaluwarsa atau tidak ditemukan. Unggah ulang file Anda.']);
        }

        return view('kompen.import.pratinjau', ['rencana' => $rencana, 'token' => $token]);
    }

    /** Kunci cache pratinjau, terikat pada akun pengimpor. */
    private function kunciCache(int $userId, string $token): string
    {
        return "impor_pratinjau:{$userId}:{$token}";
    }

    /** Riwayat import file identik sebagai data aktif pada periode lain, bila ada. */
    private function rekapPeriodeBentrok(string $hash, Periode $periode): ?RiwayatImpor
    {
        return RiwayatImpor::with('periode')
            ->where('hash_berkas', $hash)
            ->where('periode_id', '!=', $periode->id)
            // Rekap lama boleh memakai file yang sama untuk arsip periode lain;
            // yang berbahaya adalah file yang pernah diterapkan sebagai data aktif.
            ->where('mode', '!=', 'rekap')
            ->orderByDesc('id')
            ->first();
    }

    /** Kunci cache ringkasan hasil simpan, terikat pada akun pengimpor. */
    private function kunciRingkasan(int $userId, string $token): string
    {
        return "impor_ringkasan:{$userId}:{$token}";
    }

    /** Langkah 2 ke 3: simpan hasil pratinjau. Hanya bisa sekali per pratinjau. */
    public function simpan(Request $request, string $token, ImportKompenService $service): RedirectResponse
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $user = $request->user();
        $kunci = $this->kunciCache($user->id, $token);
        $data = Cache::get($kunci.':data');

        // Kedaluwarsa, sudah pernah disimpan, atau bukan milik akun ini
        if ($data === null) {
            return redirect()->route('kompen.import')
                ->withErrors(['berkas' => 'Pratinjau sudah kedaluwarsa atau sudah disimpan. Unggah ulang file Anda bila perlu.']);
        }

        // Centang dari form: nomor blok (timpa), id jumlah_kompen (nolkan), dan indeks baris (pilih)
        $input = $request->validate([
            'timpa' => ['nullable', 'array'],
            'timpa.*' => ['integer', 'min:0'],
            'nolkan' => ['nullable', 'array'],
            'nolkan.*' => ['integer', 'min:1'],
            'pilih_dikirim' => ['nullable', 'boolean'],
            'pilih' => ['nullable', 'array'],
            'pilih.*' => ['string', 'regex:/^\d+:\d+$/'],
            'konfirmasi_turun' => ['nullable', 'boolean'],
        ]);

        // Form lama tanpa penanda = simpan semua baris. Penanda tanpa isi = tidak ada yang dipilih.
        $pilih = $request->boolean('pilih_dikirim') ? ($input['pilih'] ?? []) : null;

        // Dosen wali hanya boleh mengimpor ke periode aktif (aturan yang sama dengan halaman unggah)
        $periode = Periode::findOrFail($data['periode_id']);
        $mode = $data['mode'] ?? 'aktif';
        $aktif = Periode::yangAktif();

        if ($mode === 'rekap') {
            if (! CakupanKompen::semua($user)) {
                return back()->withErrors(['simpan' => 'Mode rekap hanya dapat dijalankan admin.']);
            }
            if ($aktif === null || (int) $periode->id === (int) $aktif->id || $periode->lebihBaruDari($aktif)) {
                return back()->withErrors(['simpan' => 'Rekap hanya untuk periode sebelum periode aktif.']);
            }
        } else {
            if (! CakupanKompen::semua($user) && ! $periode->aktif) {
                return back()->withErrors(['simpan' => 'Periode ini tidak lagi aktif. Unggah ulang file Anda.']);
            }
            if ($aktif === null || (int) $periode->id !== (int) $aktif->id) {
                return back()->withErrors(['simpan' => 'Import aktif hanya untuk periode aktif. Pilih mode rekap untuk data lama.']);
            }
        }

        // Pemeriksaan ulang di sisi simpan: pratinjau bisa saja sudah usang.
        if ($mode === 'rekap' && ($bentrok = $this->rekapPeriodeBentrok($data['hash'], $periode))) {
            return back()->withErrors(['simpan' => 'File identik sudah pernah diimpor sebagai data aktif untuk periode ' . ($bentrok->periode?->label() ?? '-') . '. Periksa kembali periode PDF sebelum menjadikannya rekap.']);
        }

        // Kunci agar klik ganda atau dua tab tidak menyimpan dua kali
        $kunciSimpan = Cache::lock("impor_simpan:{$user->id}:{$token}", 120);
        if (! $kunciSimpan->get()) {
            return back()->withErrors(['simpan' => 'Import sedang diproses. Tunggu sebentar.']);
        }

        try {
            $ringkasan = $service->simpan(
                $data['hasil'], $periode, $user, $data['nama_berkas'], $data['hash'],
                $input['timpa'] ?? [], $input['nolkan'] ?? [], $pilih,
                $data['pilih_tersedia'] ?? null,
                $request->boolean('konfirmasi_turun'),
                $mode
            );
        } catch (Throwable $e) {
            report($e);   // galat lengkap masuk storage/logs/laravel.log

            return back()->withErrors(['simpan' => 'Penyimpanan gagal dan tidak ada data yang berubah. Coba lagi, atau hubungi admin bila terulang.']);
        } finally {
            $kunciSimpan->release();
        }

        // Berhasil: simpan ringkasan 1 jam untuk halaman selesai, hapus pratinjau agar tidak bisa disimpan ulang
        Cache::put($this->kunciRingkasan($user->id, $token), $ringkasan, now()->addHour());
        Cache::forget($kunci);
        Cache::forget($kunci.':data');

        return redirect()->route('kompen.import.selesai', $token);
    }

    /** Langkah 3: halaman ringkasan hasil simpan. */
    public function selesai(Request $request, string $token): View|RedirectResponse
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $ringkasan = Cache::get($this->kunciRingkasan($request->user()->id, $token));
        if ($ringkasan === null) {
            return redirect()->route('kompen.import')
                ->withErrors(['berkas' => 'Ringkasan sudah tidak tersedia. Data yang sudah disimpan tetap aman.']);
        }

        return view('kompen.import.selesai', ['ringkasan' => $ringkasan, 'token' => $token]);
    }

    /** Unduh daftar baris yang tidak disimpan sebagai CSV. */
    public function galat(Request $request, string $token): StreamedResponse
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $ringkasan = Cache::get($this->kunciRingkasan($request->user()->id, $token));
        if ($ringkasan === null || empty($ringkasan['galat'])) {
            abort(404);
        }

        return response()->streamDownload(function () use ($ringkasan) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM UTF-8 agar Excel membaca karakter dengan benar
            fputcsv($out, ['Kelas', 'NIM', 'Nama', 'Jam alpa', 'Alasan']);
            foreach ($ringkasan['galat'] as $g) {
                fputcsv($out, array_map(fn ($sel) => $this->amankanSel($sel),
                    [$g['kelas'], $g['nim'], $g['nama'], $g['jam'], $g['alasan']]));
            }
            fclose($out);
        }, 'galat-import-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Pratinjau daftar baris yang tidak disimpan, dengan isi yang sama seperti CSV-nya. */
    public function galatPratinjau(Request $request, string $token): View
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $ringkasan = Cache::get($this->kunciRingkasan($request->user()->id, $token));
        abort_if($ringkasan === null || empty($ringkasan['galat']), 404);

        return view('kompen.pratinjau-galat', [
            'galat' => $ringkasan['galat'],
            'periode_label' => $ringkasan['periode_label'] ?? null,
            'unduhUrl' => route('kompen.import.galat', $token),
            'kembaliUrl' => route('kompen.import.selesai', $token),
        ]);
    }

    /**
     * Mencegah injeksi rumus di Excel: sel yang diawali = + - @ diberi tanda petik di depannya.
     * Nama dan alasan berasal dari file yang diunggah, jadi tidak boleh dipercaya.
     */
    private function amankanSel(mixed $nilai): string
    {
        $teks = (string) $nilai;

        return preg_match('/^[=+\-@\t\r]/', $teks) ? "'".$teks : $teks;
    }
}
