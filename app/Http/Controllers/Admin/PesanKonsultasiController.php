<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\PesanKonsultasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kotak masuk pesan dari formulir "pesan ke admin" di halaman Tentang SIPKOM.
 * Hanya admin. Pesan tidak pernah dihapus agar riwayat pertanyaan tetap ada.
 */
class PesanKonsultasiController extends Controller
{
    private const PER_HALAMAN = 20;

    public function index(Request $request): View
    {
        $filter = $request->query('filter') === 'belum' ? 'belum' : 'semua';

        $daftar = PesanKonsultasi::query()
            ->when($filter === 'belum', fn ($q) => $q->where('sudah_dibaca', false))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return view('admin.pesan.index', [
            'daftar' => $daftar,
            'filter' => $filter,
            'jumlahSemua' => PesanKonsultasi::count(),
            'jumlahBaru' => PesanKonsultasi::where('sudah_dibaca', false)->count(),
        ]);
    }

    /** Tandai satu pesan sudah dibaca. */
    public function dibaca(int $id): JsonResponse
    {
        $pesan = PesanKonsultasi::findOrFail($id);

        if (! $pesan->sudah_dibaca) {
            $pesan->update(['sudah_dibaca' => true]);
            LogAktivitas::catat('pesan_dibaca', $pesan);
        }

        return response()->json([
            'pesan' => 'Pesan ditandai sudah dibaca.',
            'jumlahBaru' => PesanKonsultasi::where('sudah_dibaca', false)->count(),
        ]);
    }

    /** Tandai semua pesan sudah dibaca. */
    public function dibacaSemua(): JsonResponse
    {
        $jumlah = PesanKonsultasi::where('sudah_dibaca', false)->update(['sudah_dibaca' => true]);

        if ($jumlah > 0) {
            LogAktivitas::catat('pesan_dibaca_semua', null, null, ['jumlah' => $jumlah]);
        }

        return response()->json(['pesan' => "{$jumlah} pesan ditandai sudah dibaca.", 'jumlahBaru' => 0]);
    }
}
