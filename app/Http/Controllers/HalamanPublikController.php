<?php

namespace App\Http\Controllers;

use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\Ruang;
use App\Services\GaleriKompen;
use App\Services\KompenHitung;
use App\Services\Kompen\TampilanKumulatif;
use App\Services\UkuranHalaman;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman publik (tanpa login): Data Kompensasi, Lokasi Kompensasi, dan Galeri Kompensasi.
 *
 * Semua halaman di sini HANYA UNTUK MELIHAT. Tidak ada form, tidak ada tombol
 * ubah/hapus/tambah, dan identitas akun tidak pernah dikirim ke view.
 */
class HalamanPublikController extends Controller
{
    /** Data Kompensasi publik: ringkasan dan daftar mahasiswa berkompensasi periode aktif. */
    public function data(Request $request): View
    {
        $perHalaman = UkuranHalaman::dari($request->query('per_page'));

        $periode = Periode::yangAktif();

        // Tanpa periode aktif tidak ada data yang bisa ditampilkan
        if (! $periode) {
            return view('publik.data-kompensasi', [
                'periode' => null,
                'kartu' => null,
                'daftar' => null,
                'daftarKelas' => collect(),
                'kelasId' => null,
                'q' => '',
                'adaPencarian' => false,
                'pesan' => 'Periode kompensasi belum diatur oleh admin.',
            ]);
        }

        // Filter kelas dan pencarian nama/NIM, sama seperti cek jam di Beranda
        $daftarKelas = Kelas::pilihanBerkompen($periode);

        $kelas = $request->query('kelas');
        $kelasId = is_scalar($kelas) ? (int) $kelas : 0;
        $kelasId = $daftarKelas->has($kelasId) ? $kelasId : null;

        $q = $request->query('q', '');
        $q = is_string($q) ? mb_substr(trim($q), 0, 50) : '';

        // Semua baris kewajiban periode aktif (dibatalkan tidak dihitung).
        // Angka yang tampil memakai snapshot kumulatif; sisa tetap dari ledger.
        $baris = JumlahKompen::where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->with('mahasiswa.kelas.prodi')
            ->get();

        $ids = $baris->pluck('mahasiswa_id')->filter()->unique()->values()->all();
        $ring = KompenHitung::ringkasanBanyak($ids);
        $tampilan = TampilanKumulatif::banyak($ids, $ring);

        $semua = $baris->map(function (JumlahKompen $b) use ($ring, $tampilan) {
            $m = $b->mahasiswa;
            $id = $m?->id;
            $tm = $id ? ($tampilan[$id] ?? null) : null;
            $r = $id ? ($ring[$id] ?? null) : null;

            $total = $tm['total'] ?? (int) $b->jumlah_jam;
            $terlaksana = $tm['terlaksana'] ?? 0;
            $sisa = $tm['sisa'] ?? max(0, $total - $terlaksana);

            return [
                'id' => $id,
                'nama' => $m?->nama_mahasiswa ?? '-',
                'nim' => $m?->nim ?? '-',
                'kelas' => $m?->kelas?->label ?? '-',
                'wajib' => $total,
                'terlaksana' => $terlaksana,
                'sisa' => $sisa,
                'persen' => $tm['persen'] ?? ($total > 0 ? min(100, (int) round($terlaksana / $total * 100)) : 0),
                'status' => $tm['status'] ?? KompenHitung::TIDAK_ADA,
                'label' => $tm['label'] ?? KompenHitung::label(KompenHitung::TIDAK_ADA),
                'status_form' => $tm['status_form'] ?? 'boleh',
                'selesai' => $r !== null
                    && $r['status'] === KompenHitung::SELESAI
                    && ($tm['status_form'] ?? 'boleh') !== 'tanpa_form',
                'cari' => mb_strtolower(($m?->nama_mahasiswa ?? '').' '.($m?->nim ?? '')),
                'kelas_id' => $m?->kelas_id,
            ];
        })->sortBy('nim', SORT_NATURAL)->values();

        // Kartu ringkasan mengikuti periode dan kelas, tidak ikut pencarian
        $kartu = ['total' => 0, 'selesai' => 0, 'belum' => 0, 'sisa' => 0];
        foreach ($semua as $i) {
            if ($kelasId && $i['kelas_id'] !== $kelasId) {
                continue;
            }
            $kartu['total']++;
            $kartu['sisa'] += $i['sisa'];
            in_array($i['status'], [KompenHitung::SELESAI, 'selesai_tanpa_form'], true)
                ? $kartu['selesai']++
                : $kartu['belum']++;
        }

        $disaring = $semua
            ->when($kelasId, fn ($c) => $c->where('kelas_id', $kelasId))
            ->when($q !== '', fn ($c) => $c->filter(fn ($i) => str_contains($i['cari'], mb_strtolower($q))));

        // Pagination manual atas koleksi (data sudah dihitung di atas)
        $total = $disaring->count();
        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman = min(max(1, (int) $request->query('page', 1)), $terakhir);
        $daftar = $disaring
            ->forPage($halaman, $perHalaman)
            ->values()
            ->map(fn ($i) => array_diff_key($i, ['cari' => 1, 'kelas_id' => 1]));

        // Pesan: tidak ketemu, atau belum ada data sama sekali
        $adaPencarian = $q !== '' || $kelasId !== null;
        $pesan = null;
        if ($total === 0) {
            $pesan = $adaPencarian
                ? 'Tidak ada mahasiswa yang cocok dengan pencarian ini.'
                : 'Belum ada data kompensasi.';
        }

        return view('publik.data-kompensasi', [
            'periode' => $periode,
            'kartu' => $kartu,
            'daftar' => $daftar,
            'total' => $total,
            'halaman' => $halaman,
            'perHalaman' => $perHalaman,
            'ukuranHalaman' => UkuranHalaman::PILIHAN,
            'daftarKelas' => $daftarKelas,
            'kelasId' => $kelasId,
            'q' => $q,
            'adaPencarian' => $adaPencarian,
            'pesan' => $pesan,
        ]);
    }

    /** Lokasi Kompensasi publik: ruang aktif beserta ketersediaannya. Hanya informasi. */
    public function lokasi(): View|RedirectResponse
    {
        // Mahasiswa punya halaman aksi yang lebih lengkap (ringkasan jam, pengajuan
        // aktif, dan form). Satu pintu masuk agar tidak ada dua halaman yang mirip.
        if (auth()->user()?->role === 'mahasiswa') {
            return redirect()->route('mahasiswa.lokasi');
        }

        $ruang = Ruang::with(['pengawas', 'pengawasKedua'])
            ->with(['sesiTerbuka' => fn ($q) => $q->withCount('pengajuanAktif as aktif_count')])
            ->where('aktif', true)
            ->orderBy('nama_ruang')
            ->get()
            ->map(function (Ruang $r) {
                $sesi = $r->sesiTerbuka;
                $terpakai = (int) ($sesi?->aktif_count ?? 0);
                $kuota = (int) ($sesi?->kuota ?? $r->kuota);
                $sisa = max(0, $kuota - $terpakai);

                // Ketersediaan ditentukan sama seperti di sisi mahasiswa.
                // Ruang yang ditutup selalu "tutup", meskipun ada sesi lama tertinggal.
                $status = match (true) {
                    ! $r->status_tersedia || $sesi === null || $kuota < 1 => 'tutup',
                    $terpakai < $kuota => 'tersedia',
                    default => 'penuh',
                };

                $alasan = match ($status) {
                    'tersedia' => null,
                    'penuh' => 'Kuota sesi ini sudah terisi penuh.',
                    default => match (true) {
                        ! $r->status_tersedia => 'Ruang sedang ditutup pengawas.',
                        $sesi === null => 'Pengawas belum membuka sesi ruang ini.',
                        default => 'Kuota ruang belum diisi pengawas.',
                    },
                };

                return [
                    'ruang' => $r,
                    'foto_kartu' => $r->foto
                        ? route('publik.lokasi.foto', [
                            'ruang' => $r->id,
                            'v' => $r->updated_at?->timestamp ?? $r->id,
                        ])
                        : null,
                    'terpakai' => $terpakai,
                    'kuota' => $kuota,
                    'sisa' => $sisa,
                    'status' => $status,
                    'label_status' => match ($status) {
                        'tersedia' => 'Tersedia',
                        'penuh' => 'Penuh',
                        default => 'Tutup',
                    },
                    'alasan' => $alasan,
                    // Pencarian publik: nama ruang, pengawas, jenis pekerjaan, deskripsi.
                    'cari' => mb_strtolower(trim(implode(' ', [
                        $r->nama_ruang,
                        $r->pengawas?->nama_pengawas ?? '',
                        $r->pengawasKedua?->nama_pengawas ?? '',
                        implode(' ', array_filter((array) $r->jenis_pekerjaan, 'is_scalar')),
                        $r->deskripsi ?? '',
                    ]))),
                ];
            });

        // Ruang tersedia lebih dulu. PHP 8 mempertahankan urutan nama di dalam grup.
        $urutan = ['tersedia' => 0, 'penuh' => 1, 'tutup' => 2];
        $ruang = $ruang->sortBy(fn (array $r) => $urutan[$r['status']])->values();

        $ringkasan = [
            'total' => $ruang->count(),
            'tersedia' => $ruang->where('status', 'tersedia')->count(),
            'penuh' => $ruang->where('status', 'penuh')->count(),
            'tutup' => $ruang->where('status', 'tutup')->count(),
            'slot' => $ruang->where('status', 'tersedia')->sum('sisa'),
        ];

        return view('publik.lokasi-kompensasi', [
            'ruang' => $ruang,
            'ringkasan' => $ringkasan,
        ]);
    }

    /**
     * Foto ruang versi kecil untuk kartu publik. Hasil resize disimpan di disk
     * public agar permintaan berikutnya tidak memproses gambar lagi.
     */
    public function fotoRuang(Ruang $ruang): Response
    {
        abort_unless($ruang->aktif && $ruang->foto, 404);

        $sumber = $this->berkasFotoAman($ruang);
        abort_if($sumber === null, 404);

        $folder = 'ruang-thumb';
        $mtime = @filemtime($sumber) ?: ($ruang->updated_at?->timestamp ?? $ruang->id);
        $tujuan = Storage::disk('public')->path($folder.'/'.$ruang->id.'-'.$mtime.'.jpg');

        // shortcut: thumbnail versi lama tidak dihapus; jumlahnya kecil dan
        // sebanding dengan berapa kali foto ruang diganti.
        if (! is_file($tujuan)) {
            Storage::disk('public')->makeDirectory($folder);

            if (! $this->buatThumbnail($sumber, $tujuan)) {
                // GD tidak tersedia atau gambar terlalu besar: pakai berkas asli,
                // tetapi hanya bila berkas itu benar-benar gambar.
                abort_if(@getimagesize($sumber) === false, 404);

                return response()->file($sumber, ['Cache-Control' => 'public, max-age=3600']);
            }
        }

        return response()->file($tujuan, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }

    /**
     * Path foto harus berada di dalam folder gambar yang diizinkan.
     * Mencegah nilai foto lama/rusak seperti "images/../../.env" ikut tersaji.
     */
    private function berkasFotoAman(Ruang $ruang): ?string
    {
        $foto = (string) $ruang->foto;

        if (str_starts_with($foto, 'images/')) {
            $akar = realpath(public_path('images'));
            $kandidat = realpath(public_path($foto));
        } else {
            $akar = realpath(Storage::disk('public')->path(''));
            $kandidat = realpath(Storage::disk('public')->path($foto));
        }

        if ($akar === false || $kandidat === false || ! is_file($kandidat)) {
            return null;
        }

        $akar = rtrim($akar, '\\/').DIRECTORY_SEPARATOR;

        return str_starts_with($kandidat.DIRECTORY_SEPARATOR, $akar) ? $kandidat : null;
    }

    /** Resize gambar ke maksimal 900x700 lalu simpan sebagai JPEG kualitas 82. */
    private function buatThumbnail(string $sumber, string $tujuan): bool
    {
        if (! function_exists('imagecreatetruecolor')) {
            return false;
        }

        $info = @getimagesize($sumber);
        if ($info === false || ($info[0] * $info[1]) > 16_000_000) {
            return false;
        }

        $gambar = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sumber),
            IMAGETYPE_PNG => @imagecreatefrompng($sumber),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sumber) : false,
            default => false,
        };

        if (! $gambar) {
            return false;
        }

        // Foto ponsel sering menyimpan rotasi di EXIF; JPEG hasil resize tidak
        // membawa EXIF, jadi rotasinya harus diterapkan sekarang.
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($sumber);
            $orientasi = (int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1);
            $sudut = match ($orientasi) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };

            if ($sudut !== 0) {
                $diputar = imagerotate($gambar, $sudut, 0xFFFFFF);
                if ($diputar) {
                    imagedestroy($gambar);
                    $gambar = $diputar;
                }
            }
        }

        $lebar = imagesx($gambar);
        $tinggi = imagesy($gambar);
        $skala = min(1, 900 / $lebar, 700 / $tinggi);
        $baruLebar = max(1, (int) round($lebar * $skala));
        $baruTinggi = max(1, (int) round($tinggi * $skala));

        $kanvas = imagecreatetruecolor($baruLebar, $baruTinggi);
        if (! $kanvas) {
            imagedestroy($gambar);

            return false;
        }

        imagefilledrectangle($kanvas, 0, 0, $baruLebar, $baruTinggi, imagecolorallocate($kanvas, 255, 255, 255));
        imagecopyresampled($kanvas, $gambar, 0, 0, 0, 0, $baruLebar, $baruTinggi, $lebar, $tinggi);

        $berhasil = imagejpeg($kanvas, $tujuan, 82);

        imagedestroy($kanvas);
        imagedestroy($gambar);

        return $berhasil;
    }

    /** Galeri Kompensasi publik: dokumentasi bukti unggahan pengawas, satu kartu per pencatatan. */
    public function galeri(Request $request): View
    {
        // Saringan ruang opsional; nilai tak dikenal cukup menghasilkan daftar kosong.
        $ruangId = $request->integer('ruang') ?: null;

        return view('publik.galeri-kompensasi', [
            'galeri' => GaleriKompen::ambil(null, null, $ruangId),
            'ruang' => GaleriKompen::ruang(),
            'ruangTerpilih' => $ruangId,
            'ringkasan' => GaleriKompen::ringkasan($ruangId),
        ]);
    }
}
