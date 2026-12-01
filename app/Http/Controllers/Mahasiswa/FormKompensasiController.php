<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\Mahasiswa;
use App\Services\FormKompensasiData;
use App\Services\KompenHitung;
use Barryvdh\DomPDF\Facade\Pdf;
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
    public function __construct(private FormKompensasiData $data) {}

    /** Unduh form untuk mahasiswa yang sedang login. */
    public function sendiri(): Response
    {
        $mahasiswa = Mahasiswa::where('user_id', request()->user()->id)->first();

        abort_if($mahasiswa === null, 404);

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

        if (KompenHitung::ringkasan($data)['status'] !== KompenHitung::SELESAI) {
            return redirect()->route('publik.data')
                ->withErrors(['form' => 'Form Kompensasi baru tersedia setelah semua jam kompensasi selesai.']);
        }

        return $this->unduh($data);
    }

    private function unduh(Mahasiswa $mahasiswa): Response
    {
        $isi = $this->data->ambil($mahasiswa);

        $pdf = Pdf::loadView('mahasiswa.form-kompensasi', array_merge($isi, [
            'kop' => (array) config('sipkom.kop', []),
            'dibuat' => now()->locale('id')->translatedFormat('j F Y'),
        ]))->setPaper('a4', 'portrait');

        $nama = 'form-kompensasi-'.$mahasiswa->nim.'.pdf';

        // pratinjau=1 hanya mengubah disposisi (tampil di iframe), isi berkas tetap sama
        return request()->boolean('pratinjau') ? $pdf->stream($nama) : $pdf->download($nama);
    }
}
