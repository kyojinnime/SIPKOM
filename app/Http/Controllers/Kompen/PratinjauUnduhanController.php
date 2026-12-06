<?php

namespace App\Http\Controllers\Kompen;

use App\Http\Controllers\Controller;
use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\Periode;
use App\Models\User;
use App\Services\CakupanKompen;
use App\Services\Rekap\LaporanPerwalianData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Pratinjau sebelum mengunduh laporan kompensasi (PDF).
 * Isinya sama dengan berkas yang akan diunduh, ditampilkan sebagai tabel HTML
 * agar pengguna bisa memeriksa dulu tanpa membuka PDF.
 */
class PratinjauUnduhanController extends Controller
{
    /** Pratinjau laporan kompensasi (yang akan menjadi file .pdf). */
    public function laporan(Request $request, LaporanPerwalianData $data): View|RedirectResponse
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $siap = $this->siapkan($request);
        if ($siap instanceof RedirectResponse) {
            return $siap;
        }

        [$periode, $user, $kelasId, $dosenId] = $siap;
        $hasil = $data->ambil($user, $periode, $kelasId, $dosenId);

        return view('kompen.pratinjau-laporan', [
            'periode' => $periode,
            'baris' => $hasil['baris'],
            'keterangan' => $hasil['keterangan'],
            'kop' => (array) config('sipkom.kop', []),
            'kelasId' => $kelasId,
            'dosenId' => $dosenId,
        ]);
    }

    /**
     * Pemeriksaan dan filter yang sama dengan unduhan laporan.
     *
     * @return array{0: Periode, 1: User, 2: ?int, 3: ?int}|RedirectResponse
     */
    private function siapkan(Request $request): array|RedirectResponse
    {
        $user = $request->user();
        $admin = CakupanKompen::semua($user);

        $periode = Periode::find((int) $request->query('periode')) ?? Periode::yangAktif();
        if ($periode === null) {
            return redirect()->route('kompen.index')
                ->withErrors(['laporan' => 'Belum ada periode, pratinjau tidak bisa dibuat.']);
        }
        if (! $admin && CakupanKompen::dosenWali($user) === null) {
            return redirect()->route('kompen.index')
                ->withErrors(['laporan' => 'Data dosen wali untuk akun Anda belum terdaftar. Hubungi admin.']);
        }

        $kelasId = (int) $request->query('kelas');
        $kelasId = ($kelasId && CakupanKompen::kelas($user, $periode->id)->whereKey($kelasId)->exists()) ? $kelasId : null;

        $dosenId = $admin ? (int) $request->query('dosen') : 0;
        $dosenId = ($dosenId && DosenWali::whereKey($dosenId)->exists()) ? $dosenId : null;

        return [$periode, $user, $kelasId, $dosenId];
    }
}
