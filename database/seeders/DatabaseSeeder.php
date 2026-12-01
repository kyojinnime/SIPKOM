<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder aplikasi: akun admin awal dan data master dari Update SIPKOM.xlsx.
 * Data contoh lama (dosen/pengawas/ruang dummy) sudah dihapus dan diganti DataMasterSeeder.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            DataMasterSeeder::class,
        ]);
    }
}
