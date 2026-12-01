<?php

namespace App\Services;

use App\Models\Pengawas;
use App\Models\Ruang;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Satu-satunya tempat yang menentukan RUANG mana yang boleh diakses akun ini.
 *   - admin   : semua ruang
 *   - pengawas: ruang sebagai pengawas utama dan sebagai pengawas kedua
 *   - lain    : tidak ada (query kosong)
 * Dipakai controller (daftar) dan policy (aksi pada satu ruang) agar aturannya tidak tersebar.
 */
class CakupanRuang
{
    /** Cache per request: akun -> data pengawas, agar tidak query berulang. */
    private static array $cachePengawas = [];

    /** Data pengawas milik akun ini; null bila akun bukan pengawas atau datanya belum ada. */
    public static function pengawas(User $user): ?Pengawas
    {
        if ($user->role !== 'pengawas') {
            return null;
        }

        return self::$cachePengawas[$user->id] ??= Pengawas::where('user_id', $user->id)->first();
    }

    /** True bila akun ini admin (cakupan tidak dibatasi). */
    public static function semua(User $user): bool
    {
        return $user->role === 'admin';
    }

    /** Query ruang yang boleh diakses akun ini (utama, kedua, atau semua untuk admin). */
    public static function ruang(User $user): Builder
    {
        if (self::semua($user)) {
            return Ruang::query();
        }

        $pengawas = self::pengawas($user);
        if (!$pengawas) {
            return Ruang::query()->whereRaw('1 = 0');
        }

        return Ruang::query()->where(fn ($q) => $q
            ->where('pengawas_id', $pengawas->id)
            ->orWhere('pengawas_kedua_id', $pengawas->id));
    }

    /** True bila akun ini boleh mengakses ruang tersebut. */
    public static function bolehAkses(User $user, Ruang $ruang): bool
    {
        if (self::semua($user)) {
            return true;
        }

        $pengawas = self::pengawas($user);

        return $pengawas !== null
            && ((int) $ruang->pengawas_id === (int) $pengawas->id
                || (int) $ruang->pengawas_kedua_id === (int) $pengawas->id);
    }
}
