<?php

namespace App\Policies;

use App\Models\DosenWali;
use App\Models\Kompen;
use App\Models\User;
use App\Services\CakupanKompen;
use App\Services\CakupanRuang;

/**
 * Hak akses pada satu baris realisasi kompensasi (tabel kompen).
 *
 * Melihat: pengawas ruang itu (utama atau kedua), admin, dosen wali kelas
 * mahasiswa, dan mahasiswa pemilik baris (S3-F16).
 * Mengubah/menghapus: hanya pengawas ruang itu (utama atau kedua). Admin hanya melihat.
 */
class KompenPolicy
{
    /** Boleh membuka halaman daftar realisasi. */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'pengawas'], true);
    }

    /** Boleh melihat satu baris realisasi beserta buktinya. */
    public function view(User $user, Kompen $kompen): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        // Pemilik baris (mahasiswa) hanya untuk barisnya sendiri
        if ($user->role === 'mahasiswa') {
            return (int) $kompen->mahasiswa?->user_id === (int) $user->id;
        }

        // Pengawas: hanya ruang yang ia pegang
        if ($user->role === 'pengawas') {
            return $kompen->ruang !== null && CakupanRuang::bolehAkses($user, $kompen->ruang);
        }

        // Dosen wali: hanya kelas mahasiswa pada periode baris itu
        if ($user->role === 'dosen_wali') {
            $mahasiswa = $kompen->mahasiswa;
            $periodeId = (int) ($kompen->jumlahKompen?->periode_id ?? 0);

            return $mahasiswa !== null
                && $periodeId > 0
                && CakupanKompen::bolehAkses($user, $mahasiswa, $periodeId);
        }

        return false;
    }

    /** Boleh mengubah realisasi (jam, tanggal, kegiatan, bukti). */
    public function update(User $user, Kompen $kompen): bool
    {
        return $this->bolehKelola($user, $kompen);
    }

    /** Boleh menghapus (soft delete) realisasi. */
    public function delete(User $user, Kompen $kompen): bool
    {
        return $this->bolehKelola($user, $kompen);
    }

    /** Pemeriksaan bersama: pengawas ruang itu (utama atau kedua) dan admin. */
    private function bolehKelola(User $user, Kompen $kompen): bool
    {
        return in_array($user->role, ['pengawas', 'admin'], true)
            && $kompen->ruang !== null
            && CakupanRuang::bolehAkses($user, $kompen->ruang);
    }
}
