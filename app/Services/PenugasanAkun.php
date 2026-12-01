<?php

namespace App\Services;

use App\Models\DosenWali;
use App\Models\PenugasanDosenWali;
use App\Models\PenugasanTertunda;
use App\Models\Periode;
use Illuminate\Support\Facades\DB;

/**
 * Mengurus penugasan kelas ketika akun dosen wali dinonaktifkan atau diaktifkan kembali.
 *
 * Aturan:
 * - Dinonaktifkan: penugasan pada periode aktif dilepas dan disimpan di penugasan_tertunda.
 *   Kelas langsung tampil sebagai "belum ada dosen wali" di dashboard dan Kelola Kelas,
 *   jadi admin tidak bisa lupa mengganti.
 * - Diaktifkan kembali: hanya penugasan yang masih kosong (belum punya dosen wali lain)
 *   yang dipulihkan. Kelas yang sudah diberikan kepada orang lain tidak diambil kembali.
 */
class PenugasanAkun
{
    /** Lepas semua penugasan periode aktif milik dosen ini dan simpan untuk pemulihan. */
    public static function lepas(DosenWali $dosen): int
    {
        $periode = Periode::yangAktif();
        if ($periode === null) {
            return 0;
        }

        return DB::transaction(function () use ($dosen, $periode) {
            $penugasan = PenugasanDosenWali::where('dosen_wali_id', $dosen->id)
                ->where('periode_id', $periode->id)
                ->get();

            foreach ($penugasan as $p) {
                PenugasanTertunda::updateOrCreate(
                    ['kelas_id' => $p->kelas_id, 'periode_id' => $p->periode_id],
                    ['dosen_wali_id' => $dosen->id]
                );
            }

            $jumlah = $penugasan->count();
            PenugasanDosenWali::whereIn('id', $penugasan->pluck('id'))->delete();

            return $jumlah;
        });
    }

    /** Pulihkan penugasan yang masih kosong untuk dosen ini. Mengembalikan jumlah kelas yang pulih. */
    public static function pulihkan(DosenWali $dosen): int
    {
        $periode = Periode::yangAktif();
        if ($periode === null) {
            return 0;
        }

        return DB::transaction(function () use ($dosen, $periode) {
            $tertunda = PenugasanTertunda::where('dosen_wali_id', $dosen->id)
                ->where('periode_id', $periode->id)
                ->get();

            $pulih = 0;
            foreach ($tertunda as $t) {
                // Kelas yang sudah punya dosen wali lain tidak diambil kembali
                $terisi = PenugasanDosenWali::where('kelas_id', $t->kelas_id)
                    ->where('periode_id', $t->periode_id)
                    ->exists();

                if (! $terisi) {
                    PenugasanDosenWali::create([
                        'kelas_id' => $t->kelas_id,
                        'periode_id' => $t->periode_id,
                        'dosen_wali_id' => $dosen->id,
                    ]);
                    $pulih++;
                }

                $t->delete();
            }

            return $pulih;
        });
    }
}
