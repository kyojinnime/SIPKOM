<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\Mahasiswa;
use App\Models\PengajuanKompen;
use App\Models\Ruang;
use App\Models\SesiRuang;
use App\Services\KompenHitung;
use App\Services\Pengajuan\PengajuanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** M3 Lokasi Kompen: daftar sesi terbuka dan form pengajuan. */
class LokasiKompenController extends Controller
{
    public function index(Request $request): View
    {
        $mahasiswa = Mahasiswa::with('kelas')
            ->where('user_id', $request->user()->id)->first();

        $sesi = SesiRuang::with(['ruang.pengawas', 'ruang.pengawasKedua'])
            ->withCount('pengajuanAktif as aktif_count')
            ->whereHas('ruang', fn ($q) => $q->where('aktif', true)->where('status_tersedia', true))
            ->terbuka()
            ->orderByDesc('dibuka_pada')
            ->get();

        $aktif = $mahasiswa
            ? PengajuanKompen::with(['ruang', 'sesi'])
                ->where('mahasiswa_id', $mahasiswa->id)->aktif()->latest()->get()
            : collect();

        // Selama satu pengajuan diterima, kuota mahasiswa terkunci di ruang itu.
        $terikat = $aktif->firstWhere('status', PengajuanKompen::DITERIMA);

        // Kunci kombinasi sesi yang sudah diajukan agar tombol tidak dobel
        $sudahDiajukan = $aktif->pluck('sesi_ruang_id')->all();

        // Semua ruang aktif, agar mahasiswa tetap tahu ruang apa saja yang ada
        // walau pengawas belum membuka sesi. Tanpa ini halaman hanya berkata
        // "belum ada ruang" tanpa menjelaskan apa pun.
        $ruangAktif = Ruang::with(['pengawas', 'pengawasKedua'])
            ->with(['sesiTerbuka' => fn ($q) => $q->withCount('pengajuanAktif as aktif_count')])
            ->where('aktif', true)
            ->orderBy('nama_ruang')
            ->get()
            ->map(function (Ruang $r) {
                $sesi = $r->sesiTerbuka;
                $terpakai = (int) ($sesi?->aktif_count ?? 0);
                $kuota = (int) ($sesi?->kuota ?? $r->kuota);

                // Status tunggal agar tabel dan halaman publik tidak berbeda tafsir.
                $status = match (true) {
                    ! $r->status_tersedia || $sesi === null || $kuota < 1 => 'tutup',
                    $terpakai >= $kuota => 'penuh',
                    default => 'tersedia',
                };

                $alasan = match ($status) {
                    'tersedia' => null,
                    'penuh' => 'Kuota sesi ini sudah penuh.',
                    default => match (true) {
                        ! $r->status_tersedia => 'Ruang sedang ditutup pengawas.',
                        $sesi === null => 'Pengawas perlu membuka ulang sesi ruang ini.',
                        default => 'Kuota ruang belum diisi pengawas.',
                    },
                };

                return [
                    'ruang' => $r,
                    'sesi' => $sesi,
                    'terpakai' => $terpakai,
                    'kuota' => $kuota,
                    'status' => $status,
                    'alasan' => $alasan,
                ];
            });

        $ringkasanRuang = [
            'total' => $ruangAktif->count(),
            'tersedia' => $ruangAktif->where('status', 'tersedia')->count(),
            'penuh' => $ruangAktif->where('status', 'penuh')->count(),
            'tutup' => $ruangAktif->where('status', 'tutup')->count(),
        ];

        return view('mahasiswa.lokasi', [
            'mahasiswa' => $mahasiswa,
            'ring' => $mahasiswa ? KompenHitung::ringkasan($mahasiswa) : null,
            'sesi' => $sesi,
            'aktif' => $aktif,
            'terikat' => $terikat,
            'sudahDiajukan' => $sudahDiajukan,
            'ruangAktif' => $ruangAktif,
            'ringkasanRuang' => $ringkasanRuang,
        ]);
    }

    public function ajukan(Request $request, SesiRuang $sesi, PengajuanService $layanan): RedirectResponse
    {
        $mahasiswa = Mahasiswa::where('user_id', $request->user()->id)->first();
        if (! $mahasiswa) {
            return back()->with('galat', 'Data mahasiswa untuk akun ini belum terdaftar.');
        }

        $data = $request->validate([
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [
            'catatan.max' => 'Catatan maksimal 500 karakter.',
        ]);

        try {
            $layanan->ajukan($mahasiswa, $sesi, $data['catatan'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('sukses', 'Pengajuan terkirim. Tunggu tanggapan pengawas.');
    }
}
