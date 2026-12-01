<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKompen;
use App\Services\Pengajuan\PengajuanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** M4 Batalkan pengajuan selama masih menunggu. */
class PengajuanMahasiswaController extends Controller
{
    public function batalkan(Request $request, PengajuanKompen $pengajuan, PengajuanService $layanan): RedirectResponse
    {
        Gate::authorize('batalkan', $pengajuan);

        try {
            $layanan->batalkan($pengajuan, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('sukses', 'Pengajuan dibatalkan.');
    }
}
