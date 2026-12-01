<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengawas\RealisasiRequest;
use App\Models\Kompen;
use App\Models\Mahasiswa;
use App\Models\Ruang;
use App\Services\Realisasi\RealisasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** W5: catat, ubah, dan hapus realisasi jam kompensasi. */
class RealisasiController extends Controller
{
    public function __construct(private RealisasiService $layanan)
    {
    }

    /** Catat realisasi baru (multipart). Balasan JSON untuk daftar diawasi. */
    public function catat(RealisasiRequest $request): JsonResponse
    {
        $data = $request->validated();

        // Model diambil terpisah agar service tidak perlu menebak id
        $mahasiswa = Mahasiswa::findOrFail($data['mahasiswa_id']);
        $ruang = Ruang::findOrFail($data['ruang_id']);

        $baris = $this->layanan->catat($request->user(), [
            'mahasiswa' => $mahasiswa,
            'ruang'     => $ruang,
            'tanggal'   => $data['tanggal'],
            'jam_kredit' => (int) $data['jam_kredit'],
            'jam_mulai' => $data['jam_mulai'] ?? null,
            'jam_selesai' => $data['jam_selesai'] ?? null,
            'kegiatan'  => $data['kegiatan'] ?? null,
            'pengajuan_id' => $data['pengajuan_id'] ?? null,
            'bukti'     => $request->file('bukti', []),
        ]);

        return response()->json([
            'pesan'       => 'Realisasi dicatat.',
            'kelompok_id' => $baris->kelompok_id,
        ], 201);
    }

    /** Ubah realisasi satu kelompok. */
    public function ubah(RealisasiRequest $request, string $kelompok): JsonResponse
    {
        $data = $request->validated();

        $mahasiswa = Mahasiswa::findOrFail($data['mahasiswa_id']);
        $ruang = Ruang::findOrFail($data['ruang_id']);

        $this->layanan->ubah($kelompok, $request->user(), [
            'mahasiswa' => $mahasiswa,
            'ruang'     => $ruang,
            'tanggal'   => $data['tanggal'],
            'jam_kredit' => (int) $data['jam_kredit'],
            'jam_mulai' => $data['jam_mulai'] ?? null,
            'jam_selesai' => $data['jam_selesai'] ?? null,
            'kegiatan'  => $data['kegiatan'] ?? null,
            'pengajuan_id' => $data['pengajuan_id'] ?? null,
            'bukti'     => $request->file('bukti', []),
            'hapus_bukti' => $data['hapus_bukti'] ?? [],
        ]);

        return response()->json(['pesan' => 'Realisasi diperbarui.']);
    }

    /** Hapus (soft delete) realisasi satu kelompok. */
    public function hapus(Request $request, string $kelompok): JsonResponse
    {
        $baris = Kompen::where('kelompok_id', $kelompok)->first();
        abort_if($baris === null, 404);

        Gate::authorize('delete', $baris);

        $this->layanan->hapus($kelompok, $request->user());

        return response()->json(['pesan' => 'Realisasi dihapus.']);
    }
}
