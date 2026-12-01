<?php

namespace App\Http\Controllers;

use App\Models\Kompen;
use App\Models\KompenBukti;
use App\Services\Realisasi\BuktiService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto galeri publik.
 *
 * Foto bukti disimpan di disk privat (bukan URL publik) karena merupakan berkas
 * unggahan pengawas. Rute ini menjadi satu-satunya jalan menampilkannya di Beranda,
 * dan HANYA untuk pencatatan yang sudah selesai + divalidasi. Kelompok yang masih
 * berjalan atau sudah dihapus tidak bisa dibuka, sehingga daftar foto tidak bocor
 * sebelum pelaksanaan benar-benar selesai.
 */
class GaleriController extends Controller
{
    /** Tampilkan satu foto bukti milik pencatatan yang sudah tervalidasi. */
    public function bukti(KompenBukti $bukti): StreamedResponse
    {
        // Pastikan kelompok ini punya minimal satu baris kompen tervalidasi
        $tervalidasi = Kompen::tervalidasi()
            ->where('kelompok_id', $bukti->kelompok_id)
            ->exists();

        abort_unless($tervalidasi, 404);

        $disk = Storage::disk(BuktiService::DISK);
        abort_unless($disk->exists($bukti->jalur), 404);

        return $disk->response($bukti->jalur, $bukti->nama_asli, [
            // Boleh di-cache browser: isi berkas tidak berubah setelah diunggah
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
