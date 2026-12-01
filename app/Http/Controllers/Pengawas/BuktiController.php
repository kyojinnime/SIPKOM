<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Models\Kompen;
use App\Models\KompenBukti;
use App\Services\Realisasi\BuktiService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menampilkan foto bukti lewat rute (S3-F16). Berkas disimpan di disk privat,
 * jadi tidak ada URL publik langsung; hak akses dicek lewat KompenPolicy.
 */
class BuktiController extends Controller
{
    public function tampil(KompenBukti $bukti): StreamedResponse
    {
        // Baris aktif satu kelompok; realisasi yang sudah dihapus tidak bisa dibuka lagi
        $kompen = Kompen::with('mahasiswa', 'jumlahKompen', 'ruang')
            ->where('kelompok_id', $bukti->kelompok_id)
            ->firstOrFail();

        Gate::authorize('view', $kompen);

        abort_unless(Storage::disk(BuktiService::DISK)->exists($bukti->jalur), 404);

        return Storage::disk(BuktiService::DISK)->response($bukti->jalur, $bukti->nama_asli);
    }
}
