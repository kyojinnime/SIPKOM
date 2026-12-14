<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\FormKompensasiArsip;
use App\Models\KompenSnapshot;
use App\Models\Mahasiswa;
use App\Services\CakupanKompen;
use App\Services\FormKompensasiArsipService;
use App\Services\FormKompensasiData;
use App\Services\KompenHitung;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M5 Form Kompensasi PDF.
 *
 * Dua pintu masuk:
 * - mahasiswa yang login: data dirinya, dari halaman Kompensasi Saya
 * - publik: siapa pun yang tahu NIM mahasiswa boleh mengunduh (permintaan klien,
 *   tanpa batas unduhan). Isinya identik karena sama-sama dari database.
 *
 * Form hanya dibuat bila sisa jam mahasiswa 0 (status selesai).
 */
class FormKompensasiController extends Controller
{
    public function __construct(
        private FormKompensasiData $data,
        private FormKompensasiArsipService $arsip,
    ) {
    }

    /** Unduh form untuk mahasiswa yang sedang login. */
    public function sendiri(): Response
    {
        $mahasiswa = Mahasiswa::where('user_id', request()->user()->id)->first();

        abort_if($mahasiswa === null, 404);

        if ($this->tanpaForm($mahasiswa)) {
            return redirect()->route('kompen-saya')
                ->with('galat', 'Kamu ditandai selesai tanpa form karena tidak ada di PDF terbaru. Form tidak dapat dicetak.');
        }

        if (KompenHitung::ringkasan($mahasiswa)['status'] !== KompenHitung::SELESAI) {
            return redirect()->route('kompen-saya')
                ->with('galat', 'Form Kompensasi hanya bisa diunduh setelah semua jam kompensasi selesai.');
        }

        return $this->unduh($mahasiswa);
    }

    /** Unduh form publik berdasarkan id mahasiswa; hanya bila mahasiswa itu sudah selesai. */
    public function publik(int $mahasiswa): Response
    {
        $data = Mahasiswa::with('kelas.prodi')->find($mahasiswa);

        abort_if($data === null, 404);

        if ($this->tanpaForm($data)) {
            return redirect()->route('publik.data')
                ->withErrors(['form' => 'Mahasiswa ini ditandai selesai tanpa form karena tidak ada di PDF terbaru. Form tidak dapat dicetak.']);
        }

        if (KompenHitung::ringkasan($data)['status'] !== KompenHitung::SELESAI) {
            return redirect()->route('publik.data')
                ->withErrors(['form' => 'Form Kompensasi baru tersedia setelah semua jam kompensasi selesai.']);
        }

        return $this->unduh($data);
    }

    /** True bila snapshot terbaru menandai mahasiswa selesai karena tidak ada di PDF. */
    private function tanpaForm(Mahasiswa $mahasiswa): bool
    {
        return (bool) KompenSnapshot::terakhir($mahasiswa->id)?->selesaiTanpaForm();
    }

    /** Unduh salinan form yang sudah diarsipkan; tetap ada walau kewajiban kemudian dibatalkan. */
    public function arsip(Request $request, FormKompensasiArsip $arsip): Response
    {
        $mahasiswa = $arsip->mahasiswa;
        abort_if($mahasiswa === null, 404);

        $user = $request->user();
        abort_if($user === null, 403);

        $pemilik = $mahasiswa->user_id && (int) $mahasiswa->user_id === (int) $user->id;
        $pengelola = in_array($user->role, ['admin', 'dosen_wali'], true)
            && CakupanKompen::mahasiswa($user, null)->whereKey($mahasiswa->getKey())->exists();

        abort_unless($pemilik || $pengelola, 403);

        return $this->unduhArsip($arsip);
    }

    private function unduh(Mahasiswa $mahasiswa): Response
    {
        abort_if($this->tanpaForm($mahasiswa), 404);

        $isi = $this->data->ambil($mahasiswa);

        // Setiap form yang diunduh saat selesai ikut diarsipkan.
        $this->arsip->simpanDariIsi($mahasiswa, $isi, request()->user(), 'diunduh');

        $pdf = Pdf::loadView('mahasiswa.form-kompensasi', array_merge($isi, [
            'kop' => (array) config('sipkom.kop', []),
            'dibuat' => now()->locale('id')->translatedFormat('j F Y'),
        ]))->setPaper('a4', 'portrait');

        $nama = 'form-kompensasi-'.(Str::slug((string) $mahasiswa->nama_mahasiswa) ?: 'mahasiswa')
            .'-'.$mahasiswa->nim.'.pdf';

        // pratinjau=1 hanya mengubah disposisi (tampil di iframe), isi berkas tetap sama.
        // Berkas berisi data pribadi: jangan diindeks mesin pencari dan jangan disimpan
        // di cache bersama/proxy.
        $respons = request()->boolean('pratinjau') ? $pdf->stream($nama) : $pdf->download($nama);

        return $respons
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** Render ulang dari data beku; tidak membaca kondisi mahasiswa saat ini. */
    private function unduhArsip(FormKompensasiArsip $arsip): Response
    {
        $data = (array) $arsip->data;

        $pdf = Pdf::loadView('mahasiswa.form-kompensasi', array_merge($data, [
            'mahasiswa' => (object) [
                'nama_mahasiswa' => $data['nama'] ?? '-',
                'nim' => $data['nim'] ?? '-',
            ],
            'kop' => (array) config('sipkom.kop', []),
            'dibuat' => $data['dibuat'] ?? '-',
            'arsip' => true,
        ]))->setPaper('a4', 'portrait');

        $nama = 'form-kompensasi-arsip-'.(Str::slug((string) ($data['nama'] ?? 'mahasiswa')) ?: 'mahasiswa')
            .'-'.($data['nim'] ?? 'tanpa-nim').'.pdf';

        return $pdf->download($nama)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
