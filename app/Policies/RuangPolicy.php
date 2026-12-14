<?php

namespace App\Policies;

use App\Models\Ruang;
use App\Models\User;
use App\Services\CakupanRuang;

/**
 * Hak akses pada satu ruang kompensasi.
 * Admin lolos untuk semua. Pengawas utama dan kedua punya hak yang sama
 * (B16): ubah isi, buka/tutup, catat realisasi, laporan. Pengawas ruang lain
 * dan role lain selalu ditolak (403).
 */
class RuangPolicy
{
    /** Boleh membuka halaman Lokasi Kompensasi Saya. */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'pengawas'], true);
    }

    /** Boleh melihat satu ruang. */
    public function view(User $user, Ruang $ruang): bool
    {
        return CakupanRuang::bolehAkses($user, $ruang);
    }

    /** Boleh mengubah isi ruang (jenis pekerjaan, deskripsi, kuota, foto). */
    public function update(User $user, Ruang $ruang): bool
    {
        return CakupanRuang::bolehAkses($user, $ruang);
    }

    /** Boleh membuka atau menutup ruang. */
    public function ubahStatus(User $user, Ruang $ruang): bool
    {
        return CakupanRuang::bolehAkses($user, $ruang);
    }

    /** Boleh mencatat realisasi di ruang ini; admin boleh mewakili pengawas. */
    public function catatRealisasi(User $user, Ruang $ruang): bool
    {
        // Ruang nonaktif tidak menerima jam baru; koreksi catatan lama tetap
        // lewat policy update agar riwayat bisa dirapikan.
        return in_array($user->role, ['pengawas', 'admin'], true)
            && $ruang->aktif
            && CakupanRuang::bolehAkses($user, $ruang);
    }
}
