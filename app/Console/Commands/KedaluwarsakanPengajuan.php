<?php

namespace App\Console\Commands;

use App\Services\Pengajuan\PengajuanService;
use Illuminate\Console\Command;

/** Menandai pengajuan menunggu yang lewat 3 hari sebagai kedaluwarsa. */
class KedaluwarsakanPengajuan extends Command
{
    protected $signature = 'pengajuan:kedaluwarsa';

    protected $description = 'Tandai pengajuan kompensasi yang tidak ditanggapi 3 hari sebagai kedaluwarsa';

    public function handle(PengajuanService $layanan): int
    {
        $jumlah = $layanan->kedaluwarsakan();

        $this->info("{$jumlah} pengajuan ditandai kedaluwarsa.");

        return self::SUCCESS;
    }
}
