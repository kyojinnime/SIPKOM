<?php

namespace App\Http\Controllers\Kompen;

use App\Http\Controllers\Controller;
use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\LogAktivitas;
use App\Models\Periode;
use App\Services\CakupanKompen;
use App\Services\Rekap\LaporanPerwalianData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan PDF kompensasi seluruh mahasiswa perwalian pada satu periode.
 * Dosen wali: kelasnya sendiri. Admin: semua, dengan filter kelas dan dosen wali.
 */
class LaporanPerwalianController extends Controller
{
    public function __invoke(Request $request, LaporanPerwalianData $data): Response|RedirectResponse
    {
        // Hanya admin dan dosen wali, sama seperti halaman Data Kompen
        Gate::authorize('viewAny', JumlahKompen::class);

        $user = $request->user();
        $admin = CakupanKompen::semua($user);

        // Laporan selalu untuk satu periode
        $periode = Periode::find((int) $request->query('periode')) ?? Periode::yangAktif();
        if ($periode === null) {
            return redirect()->route('kompen.index')
                ->withErrors(['laporan' => 'Belum ada periode, laporan tidak bisa dibuat.']);
        }
        if (!$admin && CakupanKompen::dosenWali($user) === null) {
            return redirect()->route('kompen.index')
                ->withErrors(['laporan' => 'Data dosen wali untuk akun Anda belum terdaftar. Hubungi admin.']);
        }

        // Filter kelas harus dalam cakupan akun; nilai lain diabaikan
        $kelasId = (int) $request->query('kelas');
        $kelasId = ($kelasId && CakupanKompen::kelas($user, $periode->id)->whereKey($kelasId)->exists())
            ? $kelasId
            : null;

        // Filter dosen wali hanya untuk admin
        $dosenId = $admin ? (int) $request->query('dosen') : 0;
        $dosenId = ($dosenId && DosenWali::whereKey($dosenId)->exists()) ? $dosenId : null;

        $hasil = $data->ambil($user, $periode, $kelasId, $dosenId);

        // Jejak audit: laporan memuat data pribadi mahasiswa
        LogAktivitas::catat('unduh_laporan_kompensasi', null, null, [
            'periode' => $periode->id, 'kelas' => $kelasId, 'dosen' => $dosenId, 'baris' => count($hasil['baris']),
        ]);

        $namaBerkas = 'laporan-kompensasi-'
            . Str::slug($periode->semester . ' ' . $periode->tahunMulai()
                . ' ' . ($hasil['namaKelas'] ?? $hasil['namaDosen'] ?? 'semua'))
            . '.pdf';

        return Pdf::loadView('kompen.laporan-perwalian', [
            'baris'      => $hasil['baris'],
            'keterangan' => $hasil['keterangan'],
            'periode'    => $periode,
            'kop'        => (array) config('sipkom.kop', []),
            'dibuat'     => now()->locale('id')->translatedFormat('j F Y, H:i'),
        ])->setPaper('a4', 'portrait')
            ->download($namaBerkas);
    }
}
