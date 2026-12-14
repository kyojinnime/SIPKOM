<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\Notifikasi;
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
        $q = $this->kataCari($request->query('q'));

        $daftar = PesanKonsultasi::query()
            ->when($filter === 'belum', fn ($query) => $query->where('sudah_dibaca', false))
            ->when($q !== '', function ($query) use ($q) {
                $pola = '%'.$q.'%';
                $query->where(fn ($cari) => $cari
                    ->where('email', 'like', $pola)
                    ->orWhere('pertanyaan', 'like', $pola));
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        // Satu query untuk dua angka; menghindari dua COUNT terpisah di setiap muat halaman.
        $hitung = PesanKonsultasi::query()
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN sudah_dibaca = 0 THEN 1 ELSE 0 END) AS baru')
            ->first();

        return view('admin.pesan.index', [
            'daftar' => $daftar,
            'filter' => $filter,
            'q' => $q,
            'jumlahSemua' => (int) ($hitung->total ?? 0),
            'jumlahBaru' => (int) ($hitung->baru ?? 0),
        ]);
    }

    /** Tandai satu pesan sudah dibaca. */
    public function dibaca(Request $request, int $id): JsonResponse
    {
        $pesan = PesanKonsultasi::findOrFail($id);

        if (! $pesan->sudah_dibaca) {
            $pesan->update(['sudah_dibaca' => true]);
            LogAktivitas::catat('pesan_dibaca', $pesan);
        }

        // Notifikasi lonceng untuk pesan ini ikut dibaca agar badge tidak tertinggal.
        $this->tandaiNotifikasi($request, $id);

        return response()->json([
            'pesan' => 'Pesan ditandai sudah dibaca.',
            'jumlahBaru' => PesanKonsultasi::where('sudah_dibaca', false)->count(),
            'jumlahNotif' => $this->jumlahNotif($request),
        ]);
    }

    /** Tandai semua pesan sudah dibaca. */
    public function dibacaSemua(Request $request): JsonResponse
    {
        $jumlah = PesanKonsultasi::where('sudah_dibaca', false)->update(['sudah_dibaca' => true]);

        if ($jumlah > 0) {
            LogAktivitas::catat('pesan_dibaca_semua', null, null, ['jumlah' => $jumlah]);
        }

        // Semua notifikasi jenis pesan ikut dibaca; notifikasi lain tidak disentuh.
        $this->tandaiNotifikasi($request);

        return response()->json([
            'pesan' => "{$jumlah} pesan ditandai sudah dibaca.",
            'jumlahBaru' => PesanKonsultasi::where('sudah_dibaca', false)->count(),
            'jumlahNotif' => $this->jumlahNotif($request),
        ]);
    }

    /**
     * Kata kunci pencarian: batasi panjang dan buang wildcard LIKE agar pola
     * pencarian tidak bisa dikendalikan dari URL.
     */
    private function kataCari(mixed $nilai): string
    {
        if (! is_string($nilai)) {
            return '';
        }

        $teks = str_replace(['%', '_', '\\'], ' ', mb_substr($nilai, 0, 100));

        return trim(preg_replace('/\s+/u', ' ', $teks) ?? '');
    }

    /**
     * Tandai notifikasi pesan milik admin yang sedang login.
     * Tanpa $id: semua notifikasi pesan. Dengan $id: hanya notifikasi pesan itu.
     */
    private function tandaiNotifikasi(Request $request, ?int $id = null): void
    {
        $notifikasi = Notifikasi::milik($request->user()->id)
            ->where('jenis', 'pesan_konsultasi')
            ->belumDibaca();

        if ($id !== null) {
            $notifikasi->where('tautan', route('admin.pesan.index', [], false).'#pesan-'.$id);
        }

        $notifikasi->update(['dibaca_pada' => now()]);
    }

    private function jumlahNotif(Request $request): int
    {
        return Notifikasi::milik($request->user()->id)->belumDibaca()->count();
    }
}
