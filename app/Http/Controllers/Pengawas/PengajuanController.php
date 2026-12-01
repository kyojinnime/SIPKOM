<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKompen;
use App\Models\SesiRuang;
use App\Services\CakupanRuang;
use App\Services\Pengajuan\PengajuanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** W3 Pengajuan masuk: daftar, terima, dan tolak. */
class PengajuanController extends Controller
{
    private const PER_HALAMAN = 25;

    private const STATUS = ['menunggu', 'diterima', 'ditolak', 'dibatalkan', 'kedaluwarsa'];

    public function index(Request $request, PengajuanService $layanan): View
    {
        // Kedaluwarsa malas: tidak bergantung pada scheduler saat halaman dibuka
        $layanan->kedaluwarsakan();

        $user = $request->user();
        $ruangIds = CakupanRuang::ruang($user)->pluck('id');

        $daftarRuang = CakupanRuang::ruang($user)->orderBy('nama_ruang')->get();
        $daftarSesi = SesiRuang::with('ruang')
            ->whereIn('ruang_id', $ruangIds)
            ->orderByDesc('dibuka_pada')->limit(50)->get();

        $status = in_array($request->query('status'), self::STATUS, true)
            ? $request->query('status') : 'menunggu';

        $ruangId = (int) $request->query('ruang');
        $ruangId = $daftarRuang->contains('id', $ruangId) ? $ruangId : 0;

        $sesiId = (int) $request->query('sesi');
        $sesiId = $daftarSesi->contains('id', $sesiId) ? $sesiId : 0;

        $q = trim(mb_substr((string) $request->query('q', ''), 0, 50));

        $dasar = PengajuanKompen::with(['mahasiswa.kelas', 'ruang', 'sesi'])
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->when($sesiId, fn ($qr) => $qr->where('sesi_ruang_id', $sesiId))
            ->when($q !== '', fn ($qr) => $qr->whereHas('mahasiswa', fn ($m) => $m
                ->where('nama_mahasiswa', 'like', "%{$q}%")->orWhere('nim', 'like', "%{$q}%")));

        // Hitungan pil status memakai filter ruang/sesi/pencarian, bukan filter status
        $hitung = (clone $dasar)->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')->pluck('jumlah', 'status');

        $daftar = (clone $dasar)->where('status', $status)
            ->orderBy('batas_waktu')->orderByDesc('id')
            ->paginate(self::PER_HALAMAN)->withQueryString();

        return view('pengawas.pengajuan.index', [
            'daftar'       => $daftar,
            'daftarRuang'  => $daftarRuang,
            'daftarSesi'   => $daftarSesi,
            'ruangId'      => $ruangId,
            'sesiId'       => $sesiId,
            'status'       => $status,
            'q'            => $request->query('q', ''),
            'hitung'       => $hitung,
            'total'        => (int) $hitung->sum(),
        ]);
    }

    public function terima(Request $request, PengajuanKompen $pengajuan, PengajuanService $layanan)
    {
        Gate::authorize('proses', $pengajuan);

        try {
            $layanan->terima($pengajuan, $request->user());
        } catch (ValidationException $e) {
            return $this->gagal($request, $e);
        }

        return $this->berhasil($request, 'Pengajuan diterima.');
    }

    public function tolak(Request $request, PengajuanKompen $pengajuan, PengajuanService $layanan)
    {
        Gate::authorize('proses', $pengajuan);

        $data = $request->validate([
            'alasan' => ['nullable', 'string', 'max:255'],
        ], [
            'alasan.max' => 'Alasan maksimal 255 karakter.',
        ]);

        try {
            $layanan->tolak($pengajuan, $request->user(), $data['alasan'] ?? null);
        } catch (ValidationException $e) {
            return $this->gagal($request, $e);
        }

        return $this->berhasil($request, 'Pengajuan ditolak.');
    }

    private function berhasil(Request $request, string $pesan)
    {
        if ($request->expectsJson()) {
            return response()->json(['pesan' => $pesan]);
        }

        return back()->with('sukses', $pesan);
    }

    private function gagal(Request $request, ValidationException $e)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $e->validator->errors()->first(),
                'errors'  => $e->errors(),
            ], 422);
        }

        return back()->withErrors($e->errors());
    }
}
