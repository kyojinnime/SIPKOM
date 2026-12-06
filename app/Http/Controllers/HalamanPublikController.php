<?php

namespace App\Http\Controllers;

use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\Ruang;
use App\Services\GaleriKompen;
use App\Services\KompenHitung;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman publik (tanpa login): Data Kompensasi, Lokasi Kompensasi, dan Galeri Kompensasi.
 *
 * Semua halaman di sini HANYA UNTUK MELIHAT. Tidak ada form, tidak ada tombol
 * ubah/hapus/tambah, dan tidak ada jalan masuk ke data pribadi: NIM disamarkan
 * dan identitas akun tidak pernah dikirim ke view.
 */
class HalamanPublikController extends Controller
{
    private const PER_HALAMAN = 20;

    /** Pilihan jumlah baris per halaman yang boleh dipakai lewat alamat. */
    private const UKURAN_HALAMAN = [20, 50, 100, 200, 500, 1000];

    /** Data Kompensasi publik: ringkasan dan daftar mahasiswa berkompensasi periode aktif. */
    public function data(Request $request): View
    {
        $ukuran = $request->query('per_page');
        $ukuran = is_scalar($ukuran) ? (int) $ukuran : 0;
        $perHalaman = in_array($ukuran, self::UKURAN_HALAMAN, true) ? $ukuran : self::PER_HALAMAN;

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
        // denganJamTerlaksana menghitung jam terlaksana KHUSUS baris/periode ini,
        // supaya angka wajib, terlaksana, dan sisa berada pada periode yang sama.
        $baris = JumlahKompen::where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->denganJamTerlaksana()
            ->with('mahasiswa.kelas.prodi')
            ->get();

        $semua = $baris->map(function (JumlahKompen $b) {
            $m = $b->mahasiswa;
            $wajib = (int) $b->jumlah_jam;
            $terlaksana = (int) ($b->jam_terlaksana ?? 0);
            $status = KompenHitung::tentukanStatus($wajib, $terlaksana, 1, 0);

            return [
                'id' => $m?->id,
                'nama' => $m?->nama_mahasiswa ?? '-',
                'nim' => $m?->nim_samar ?? '-',        // NIM selalu disamarkan untuk publik
                'kelas' => $m?->kelas?->label ?? '-',
                'wajib' => $wajib,
                'terlaksana' => $terlaksana,
                'sisa' => max(0, $wajib - $terlaksana),
                'status' => $status,
                'label' => KompenHitung::label($status),
                'cari' => mb_strtolower(($m?->nama_mahasiswa ?? '').' '.($m?->nim ?? '')),
                'kelas_id' => $m?->kelas_id,
                // NIM penuh dipakai untuk urutan; yang ditampilkan tetap versi samar.
                'nim_urut' => $m?->nim ?? '',
            ];
        })->sortBy('nim_urut', SORT_NATURAL)->values();

        // Tombol unduh form bergantung pada sisa TOTAL semua periode, bukan periode aktif saja.
        // Satu query ringkasan untuk semua mahasiswa di halaman ini.
        $ring = KompenHitung::ringkasanBanyak($semua->pluck('id')->filter()->all());
        $semua = $semua->map(function (array $i) use ($ring) {
            $i['selesai'] = ($ring[$i['id']]['status'] ?? null) === KompenHitung::SELESAI;

            return $i;
        });

        // Kartu ringkasan mengikuti periode dan kelas, tidak ikut pencarian
        $kartu = ['total' => 0, 'selesai' => 0, 'belum' => 0, 'sisa' => 0];
        foreach ($semua as $i) {
            if ($kelasId && $i['kelas_id'] !== $kelasId) {
                continue;
            }
            $kartu['total']++;
            $kartu['sisa'] += $i['sisa'];
            $i['status'] === KompenHitung::SELESAI ? $kartu['selesai']++ : $kartu['belum']++;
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
            ->map(fn ($i) => array_diff_key($i, ['cari' => 1, 'nim_urut' => 1, 'kelas_id' => 1]));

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
            'ukuranHalaman' => self::UKURAN_HALAMAN,
            'daftarKelas' => $daftarKelas,
            'kelasId' => $kelasId,
            'q' => $q,
            'adaPencarian' => $adaPencarian,
            'pesan' => $pesan,
        ]);
    }

    /** Lokasi Kompensasi publik: ruang aktif beserta ketersediaannya. Hanya informasi. */
    public function lokasi(): View
    {
        $ruang = Ruang::with(['pengawas', 'pengawasKedua'])
            ->with(['sesiTerbuka' => fn ($q) => $q->withCount('pengajuanAktif as aktif_count')])
            ->where('aktif', true)
            ->orderByDesc('status_tersedia')
            ->orderBy('nama_ruang')
            ->get()
            ->map(function (Ruang $r) {
                $sesi = $r->sesiTerbuka;
                $terpakai = $sesi?->aktif_count ?? 0;
                $kuota = (int) ($sesi?->kuota ?? $r->kuota);

                // Ketersediaan ditentukan sama seperti di sisi mahasiswa
                $tersedia = $r->status_tersedia
                    && $sesi !== null
                    && $kuota > 0
                    && $terpakai < $kuota;

                return [
                    'ruang' => $r,
                    'terpakai' => $terpakai,
                    'kuota' => $kuota,
                    'tersedia' => $tersedia,
                    'label_status' => $tersedia ? 'Tersedia' : ($sesi !== null ? 'Penuh' : 'Tutup'),
                ];
            });

        return view('publik.lokasi-kompensasi', ['ruang' => $ruang]);
    }

    /** Galeri Kompensasi publik: dokumentasi bukti unggahan pengawas, satu kartu per pencatatan. */
    public function galeri(): View
    {
        return view('publik.galeri-kompensasi', ['galeri' => GaleriKompen::ambil()]);
    }
}
