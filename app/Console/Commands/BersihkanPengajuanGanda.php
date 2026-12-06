<?php

namespace App\Console\Commands;

use App\Models\PengajuanKompen;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Aturan baru: selama diterima di satu ruang, mahasiswa tidak boleh punya
 * pengajuan aktif lain. Perintah ini merapikan data lama yang melanggar aturan itu.
 */
class BersihkanPengajuanGanda extends Command
{
    protected $signature = 'pengajuan:bersihkan';

    protected $description = 'Batalkan pengajuan menunggu/ganda bagi mahasiswa yang sudah diterima di satu ruang';

    public function handle(): int
    {
        $jumlah = 0;

        DB::transaction(function () use (&$jumlah) {
            $mahasiswaIds = PengajuanKompen::where('status', PengajuanKompen::DITERIMA)
                ->distinct()->pluck('mahasiswa_id');

            foreach ($mahasiswaIds as $mahasiswaId) {
                $diterima = PengajuanKompen::where('mahasiswa_id', $mahasiswaId)
                    ->where('status', PengajuanKompen::DITERIMA)
                    ->orderByDesc('diproses_pada')
                    ->orderByDesc('id')
                    ->get();

                // Bila data lama punya lebih dari satu "diterima", pertahankan yang terbaru.
                foreach ($diterima->slice(1) as $berlebih) {
                    $berlebih->update([
                        'status'       => PengajuanKompen::DIBATALKAN,
                        'alasan_tolak' => 'Dibatalkan otomatis: sudah ada pengajuan diterima lain.',
                        'diproses_pada' => now(),
                    ]);
                    $jumlah++;
                }

                // Pengajuan menunggu tidak boleh hidup berdampingan dengan pengajuan diterima.
                $menunggu = PengajuanKompen::where('mahasiswa_id', $mahasiswaId)
                    ->where('status', PengajuanKompen::MENUNGGU)
                    ->get();

                foreach ($menunggu as $p) {
                    $p->update([
                        'status'       => PengajuanKompen::DIBATALKAN,
                        'alasan_tolak' => 'Dibatalkan otomatis: mahasiswa sudah diterima di ruang lain.',
                        'diproses_pada' => now(),
                    ]);
                    $jumlah++;
                }
            }
        });

        $this->info("{$jumlah} pengajuan dibatalkan agar aturan satu-ruang terpenuhi.");

        return self::SUCCESS;
    }
}
