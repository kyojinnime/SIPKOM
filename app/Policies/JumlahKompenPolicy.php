<?php

namespace App\Policies;

use App\Models\JumlahKompen;
use App\Models\User;
use App\Services\CakupanKompen;

/**
 * Hak akses pada satu baris jam kompensasi wajib (jumlah_kompen).
 * Admin lolos untuk semua. Dosen wali hanya untuk mahasiswa pada kelas yang
 * ditugaskan kepadanya di periode baris itu. Role lain selalu ditolak (403).
 */
class JumlahKompenPolicy
{
    /** Boleh membuka halaman daftar Data Kompen. */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'dosen_wali'], true);
    }

    /** Boleh menambah kewajiban baru (admin, atau dosen wali). */
    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Boleh menghapus satu baris kewajiban. */
    public function delete(User $user, JumlahKompen $baris): bool
    {
        return ! $baris->selesai_tanpa_form && $this->dalamCakupan($user, $baris);
    }

    /** Boleh melihat satu baris (detail progres). */
    public function view(User $user, JumlahKompen $baris): bool
    {
        return $this->dalamCakupan($user, $baris);
    }

    /** Boleh mengubah jam wajib. Baris "selesai tanpa form" dikunci sampai import berikutnya. */
    public function update(User $user, JumlahKompen $baris): bool
    {
        return ! $baris->selesai_tanpa_form && $this->dalamCakupan($user, $baris);
    }

    /** Boleh membatalkan kewajiban. */
    public function batalkan(User $user, JumlahKompen $baris): bool
    {
        return ! $baris->selesai_tanpa_form && $this->dalamCakupan($user, $baris);
    }

    /** Pemeriksaan bersama: role berhak DAN mahasiswa baris ini ada dalam cakupan pada periode baris. */
    private function dalamCakupan(User $user, JumlahKompen $baris): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        $mahasiswa = $baris->mahasiswa;

        return $mahasiswa !== null
            && CakupanKompen::bolehAkses($user, $mahasiswa, (int) $baris->periode_id);
    }
}