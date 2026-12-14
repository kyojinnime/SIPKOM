<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengawas\SelesaikanPengajuanRequest;
use App\Models\PengajuanKompen;
use App\Models\SesiRuang;
use App\Services\CakupanRuang;
use App\Services\Pengajuan\PengajuanService;
use App\Services\Realisasi\RealisasiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** W3 Pengajuan masuk: daftar, terima, dan tolak. */
class PengajuanController extends Controller
{
    private const PER_HALAMAN = 25;

    private const STATUS = ['menunggu', 'diterima', 'ditolak', 'dibatalkan', 'kedaluwarsa', 'selesai'];

    public function index(Request $request, PengajuanService $layanan): View
    {
        // Kedaluwarsa malas: tidak bergantung pada scheduler saat halaman dibuka
        $layanan->kedaluwarsakan();

        $user = $request->user();

        // Satu query untuk cakupan ruang, dipakai daftar maupun filter.
        $daftarRuang = CakupanRuang::ruang($user)->orderBy('nama_ruang')->get();
        $ruangIds = $daftarRuang->pluck('id');

        $status = in_array($request->query('status'), self::STATUS, true)
            ? $request->query('status') : 'menunggu';

        $ruangId = (int) $request->query('ruang');
        $ruangId = $daftarRuang->contains('id', $ruangId) ? $ruangId : 0;

        // Pilihan sesi mengikuti ruang yang dipilih agar filter tidak
        // menampilkan sesi ruang lain lalu menghasilkan daftar kosong.
        $daftarSesi = SesiRuang::with('ruang')
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->orderByDesc('dibuka_pada')->limit(50)->get();

        $sesiId = (int) $request->query('sesi');
        $sesiTerpilih = $sesiId > 0
            ? SesiRuang::with('ruang')->whereIn('ruang_id', $ruangIds)->find($sesiId)
            : null;

        // Sesi harus ada di cakupan dan cocok dengan ruang yang dipilih.
        if ($sesiTerpilih && $ruangId && (int) $sesiTerpilih->ruang_id !== $ruangId) {
            $sesiTerpilih = null;
        }

        // Sesi lama yang tidak masuk 50 terbaru tetap bisa dibuka lewat tautan.
        if ($sesiTerpilih && !$daftarSesi->contains('id', $sesiTerpilih->id)) {
            $daftarSesi->push($sesiTerpilih);
        }

        $sesiId = $sesiTerpilih?->id ?? 0;

        // Hanya string yang dipakai; ?q[]=... tidak boleh memicu peringatan PHP.
        $qMentah = $request->query('q');
        $q = is_string($qMentah) ? trim(mb_substr($qMentah, 0, 50)) : '';

        $dasar = PengajuanKompen::with(['mahasiswa.kelas', 'ruang', 'sesi'])
            ->whereIn('ruang_id', $ruangIds)
            ->when($ruangId, fn ($qr) => $qr->where('ruang_id', $ruangId))
            ->when($sesiId, fn ($qr) => $qr->where('sesi_ruang_id', $sesiId))
            ->when($q !== '', fn ($qr) => $qr->whereHas('mahasiswa', fn ($m) => $m
                ->where(fn ($cari) => $cari
                    ->where('nama_mahasiswa', 'like', "%{$q}%")
                    ->orWhere('nim', 'like', "%{$q}%"))));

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
            'q'            => $q,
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

    /**
     * Selesaikan pengajuan yang diterima: opsional catat realisasi jam terakhir,
     * lalu tutup pengajuan dan lepas kuota mahasiswa untuk ruang lain.
     */
    public function selesaikan(
        SelesaikanPengajuanRequest $request,
        PengajuanKompen $pengajuan,
        PengajuanService $pengajuanService,
        RealisasiService $realisasiService
    ) {
        $pesan = DB::transaction(function () use ($request, $pengajuan, $pengajuanService, $realisasiService) {
            $pengajuan->loadMissing('mahasiswa', 'ruang');

            if ($request->boolean('catat_jam')) {
                $data = $request->validated();

                $realisasiService->catat($request->user(), [
                    'mahasiswa'    => $pengajuan->mahasiswa,
                    'ruang'        => $pengajuan->ruang,
                    'tanggal'      => $data['tanggal'],
                    'jam_kredit'   => (int) $data['jam_kredit'],
                    'jam_mulai'    => $data['jam_mulai'] ?? null,
                    'jam_selesai'  => $data['jam_selesai'] ?? null,
                    'kegiatan'     => $data['kegiatan'] ?? null,
                    'pengajuan_id' => $pengajuan->id,
                    'bukti'        => $request->file('bukti', []),
                ]);
            }

            $pengajuanService->selesaikan($pengajuan, $request->user());

            return 'Kompensasi di ' . ($pengajuan->ruang?->nama_ruang ?? 'ruang')
                . ' selesai. Kuota kamu sudah bebas.';
        });

        if ($request->expectsJson()) {
            return response()->json(['pesan' => $pesan]);
        }

        return back()->with('sukses', $pesan);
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
