<?php

namespace App\Policies;

use App\Models\PengajuanKompen;
use App\Models\User;
use App\Services\CakupanRuang;

/** Hak akses satu pengajuan kompensasi. */
class PengajuanPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['mahasiswa', 'pengawas', 'admin'], true);
    }

    public function view(User $user, PengajuanKompen $pengajuan): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        if ($user->role === 'mahasiswa') {
            return (int) $pengajuan->mahasiswa?->user_id === (int) $user->id;
        }

        return $user->role === 'pengawas'
            && $pengajuan->ruang !== null
            && CakupanRuang::bolehAkses($user, $pengajuan->ruang);
    }

    /** Mahasiswa membatalkan pengajuannya sendiri selama masih menunggu. */
    public function batalkan(User $user, PengajuanKompen $pengajuan): bool
    {
        return $user->role === 'mahasiswa'
            && (int) $pengajuan->mahasiswa?->user_id === (int) $user->id
            && $pengajuan->status === PengajuanKompen::MENUNGGU;
    }

    /** Pengawas ruang (utama atau kedua) dan admin boleh memproses. */
    public function proses(User $user, PengajuanKompen $pengajuan): bool
    {
        return in_array($user->role, ['pengawas', 'admin'], true)
            && $pengajuan->ruang !== null
            && CakupanRuang::bolehAkses($user, $pengajuan->ruang);
    }
}
