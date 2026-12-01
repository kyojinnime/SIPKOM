<?php

namespace App\Console\Commands;

use App\Models\LogAktivitas;
use App\Models\Ruang;
use App\Models\SesiRuang;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menyelaraskan data lama setelah tabel sesi_ruang ada (Sprint 4).
 *
 * Masalah yang diperbaiki:
 *  - Ada ruang berstatus "dibuka" (status_tersedia = true) tetapi belum punya
 *    baris sesi_ruang. Akibatnya halaman mahasiswa tidak menampilkan ruang apa pun.
 *  - Ada ruang "dibuka" dengan kuota kosong. Aturan B18 melarang ini, jadi
 *    ruangnya ditutup agar pengawas membukanya lewat alur normal.
 *
 * Perintah ini tidak menghapus data. Aman dijalankan berulang (idempoten).
 */
class RapikanSesiRuang extends Command
{
    protected $signature = 'sipkom:rapikan-sesi {--dry-run : Tampilkan rencana tanpa mengubah data}';

    protected $description = 'Buat sesi terbuka untuk ruang yang sudah dibuka tanpa sesi, dan tutup ruang berkuota kosong';

    public function handle(): int
    {
        $kering = (bool) $this->option('dry-run');

        $dibuat = 0;
        $ditutup = 0;
        $sudah = 0;

        $ruangTerbuka = Ruang::where('aktif', true)->where('status_tersedia', true)
            ->orderBy('nama_ruang')
            ->get();

        foreach ($ruangTerbuka as $ruang) {
            $punyaSesi = SesiRuang::where('ruang_id', $ruang->id)->whereNull('ditutup_pada')->exists();

            if ($punyaSesi) {
                $sudah++;
                continue;
            }

            // Kuota kosong = tidak sah dibuka. Tutup agar konsisten dan pengawas membuka ulang.
            if ((int) $ruang->kuota < 1) {
                $this->line("  - {$ruang->nama_ruang}: kuota kosong, status dibuka ditutup.");
                $ditutup++;

                if (!$kering) {
                    DB::transaction(function () use ($ruang) {
                        $ruang->update(['status_tersedia' => false]);
                        LogAktivitas::catat('ruang_tutup', $ruang, ['status_tersedia' => true], [
                            'status_tersedia' => false,
                            'alasan'          => 'rapikan-sesi: kuota kosong',
                        ]);
                    });
                }

                continue;
            }

            $this->line("  - {$ruang->nama_ruang}: dibuat sesi terbuka (kuota {$ruang->kuota}).");
            $dibuat++;

            if ($kering) {
                continue;
            }

            DB::transaction(function () use ($ruang) {
                $sesi = SesiRuang::create([
                    'ruang_id'    => $ruang->id,
                    'kuota'       => (int) $ruang->kuota,
                    'dibuka_pada' => $ruang->updated_at ?? now(),
                    'dibuka_oleh' => null,
                ]);

                LogAktivitas::catat('sesi_buka', $sesi, null, [
                    'ruang_id' => $ruang->id,
                    'kuota'    => $sesi->kuota,
                    'sumber'   => 'rapikan-sesi',
                ]);
            });
        }

        $this->newLine();
        $this->info(($kering ? '[dry-run] ' : '') . "Sesi dibuat: {$dibuat}, ruang ditutup: {$ditutup}, sudah konsisten: {$sudah}.");

        return self::SUCCESS;
    }
}
