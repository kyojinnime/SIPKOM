<?php

namespace App\Http\Controllers;

use App\Models\JumlahKompen;
use App\Models\SesiRuang;
use App\Services\CakupanKompen;
use App\Services\CakupanRuang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Halaman pratinjau sebelum mengunduh berkas PDF.
 *
 * Halaman ini tidak menyusun ulang isi dokumen: iframe memuat rute unduhan yang
 * sama dengan mode tampil (pratinjau=1), jadi yang terlihat pasti sama dengan
 * berkas yang diunduh. Aksi unduh di halaman ini memakai rute tanpa pratinjau.
 *
 * Hak akses tetap diperiksa oleh controller pemilik dokumen saat iframe dimuat.
 */
class PratinjauController extends Controller
{
    /** Form Pelaksanaan Kompensasi: versi publik. */
    public function formPublik(int $mahasiswa): View
    {
        return $this->tampil(
            'Pratinjau Form Pelaksanaan Kompensasi',
            'Periksa isi form di bawah. Berkas PDF diunduh dengan isi yang sama.',
            $this->dokumen(route('publik.form', $mahasiswa)),
            route('publik.form', $mahasiswa),
            route('publik.data'),
            'Kembali ke Data Kompensasi',
            'Form Kompensasi'
        );
    }

    /** Form Pelaksanaan Kompensasi: versi mahasiswa yang login. */
    public function formSendiri(): View
    {
        return $this->tampil(
            'Pratinjau Form Pelaksanaan Kompensasi',
            'Periksa isi form di bawah. Berkas PDF diunduh dengan isi yang sama.',
            $this->dokumen(route('mahasiswa.form')),
            route('mahasiswa.form'),
            route('kompen-saya'),
            'Kembali ke Kompensasi Saya',
            'Form Kompensasi'
        );
    }

    /**
     * Form Pelaksanaan Kompensasi: pratinjau dari halaman detail mahasiswa.
     * Dosen wali hanya untuk mahasiswa dalam cakupannya; admin untuk semua.
     */
    public function formPerwalian(Request $request, int $mahasiswa): View
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        abort_unless(
            CakupanKompen::mahasiswa($request->user(), null)->whereKey($mahasiswa)->exists(),
            403
        );

        return $this->tampil(
            'Pratinjau Form Pelaksanaan Kompensasi',
            'Periksa isi form di bawah. Berkas PDF diunduh dengan isi yang sama.',
            $this->dokumen(route('publik.form', $mahasiswa)),
            route('publik.form', $mahasiswa),
            route('kompen.mahasiswa', $mahasiswa),
            'Kembali ke Detail Mahasiswa',
            'Form Kompensasi'
        );
    }

    /** Laporan realisasi per ruang. Hanya ruang dalam cakupan akun. */
    public function laporanRuang(Request $request): View
    {
        // Cakupan ruang diperiksa di sini, bukan hanya saat iframe memuat dokumennya
        $ruangId = (int) $request->query('ruang');
        abort_unless(
            $ruangId > 0 && CakupanRuang::ruang($request->user())->whereKey($ruangId)->exists(),
            403
        );

        return $this->tampil(
            'Pratinjau Laporan per Ruang',
            'Periksa isi laporan di bawah. Berkas PDF diunduh dengan isi yang sama.',
            $this->dokumen(route('pengawas.laporan', $request->query())),
            route('pengawas.laporan', $request->query()),
            route('pengawas.laporan'),
            'Kembali ke Laporan',
            'Laporan per Ruang'
        );
    }

    /** Laporan satu sesi buka kompensasi. Hanya sesi di ruang dalam cakupan akun. */
    public function laporanSesi(Request $request, int $sesi): View
    {
        $data = SesiRuang::with('ruang')->find($sesi);
        abort_if($data === null || $data->ruang === null, 404);
        abort_unless(CakupanRuang::bolehAkses($request->user(), $data->ruang), 403);

        return $this->tampil(
            'Pratinjau Laporan Sesi',
            'Periksa isi laporan di bawah. Berkas PDF diunduh dengan isi yang sama.',
            $this->dokumen(route('pengawas.laporan.sesi', $sesi)),
            route('pengawas.laporan.sesi', $sesi),
            route('pengawas.laporan'),
            'Kembali ke Laporan',
            'Laporan Sesi'
        );
    }

    /** Alamat dokumen dalam mode tampil (disposisi inline), untuk iframe. */
    private function dokumen(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'pratinjau=1';
    }

    /** Halaman pratinjau yang sama untuk semua dokumen PDF. */
    private function tampil(
        string $judul,
        string $subjudul,
        string $dokumenUrl,
        string $unduhUrl,
        string $kembaliUrl,
        string $kembaliLabel,
        string $labelUnduh
    ): View {
        return view('pratinjau-pdf', [
            'judul' => $judul,
            'subjudul' => $subjudul,
            'dokumenUrl' => $dokumenUrl,
            'unduhUrl' => $unduhUrl,
            'kembaliUrl' => $kembaliUrl,
            'kembaliLabel' => $kembaliLabel,
            'labelUnduh' => $labelUnduh,
        ]);
    }
}
