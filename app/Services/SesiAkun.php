<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Memutus akses lama setelah password direset atau diganti.
 *
 * Yang diputus:
 * - cookie "ingat saya" (remember token dikosongkan, cookie lama tidak bisa membuat sesi baru);
 * - semua sesi database milik akun, kecuali sesi yang sedang dipakai bila diminta.
 */
class SesiAkun
{
    /**
     * @param  string|null  $kecualiSesiId  sesi yang tetap dipertahankan (biasanya sesi saat ini)
     */
    public static function putuskan(User $user, ?string $kecualiSesiId = null): void
    {
        // Kolom remember_token tidak ada di $fillable, jadi pakai forceFill.
        $user->forceFill(['remember_token' => null])->save();

        // Sesi file/array tidak punya baris database untuk dihapus.
        if (config('session.driver') !== 'database') {
            return;
        }

        $query = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id);

        if ($kecualiSesiId !== null) {
            $query->where('id', '!=', $kecualiSesiId);
        }

        $query->delete();
    }
}
