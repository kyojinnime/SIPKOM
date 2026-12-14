<?php

namespace App\Services;

use App\Models\DosenWali;
use App\Models\Pengawas;
use App\Models\User;

/**
 * Satu pintu pencarian akun untuk login dan lupa password.
 * Menerima username, email, atau NIP (boleh berspasi/titik/strip).
 */
class PencariAkun
{
    public function cari(string $pengenal): ?User
    {
        $pengenal = trim($pengenal);
        if ($pengenal === '') {
            return null;
        }

        $akun = User::where('username', $pengenal)->first()
            ?? User::where('email', $pengenal)->first();

        if ($akun) {
            return $akun;
        }

        // NIP boleh diketik dengan spasi, titik, atau strip.
        $nomor = preg_replace('/[\s.\-]/', '', $pengenal) ?? '';

        if (! ctype_digit($nomor) || strlen($nomor) < 8 || strlen($nomor) > 30) {
            return null;
        }

        $kandidat = DosenWali::with('user')->where('nip', $nomor)->get()
            ->merge(Pengawas::with('user')->where('nip', $nomor)->get())
            ->pluck('user')
            ->filter()
            ->unique('id')
            ->values();

        // Satu NIP harus menunjuk tepat satu akun; data lama yang ganda gagal tertutup.
        if ($kandidat->count() !== 1) {
            return null;
        }

        $user = $kandidat->first();

        return in_array($user->role, ['dosen_wali', 'pengawas'], true) ? $user : null;
    }
}
