<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan yang sudah selesai di satu ruang tidak lagi menahan kuota mahasiswa.
 * Status baru "selesai" dipisahkan dari "diterima" agar riwayat penerimaan tetap utuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_kompen', function (Blueprint $table) {
            $table->timestamp('selesai_pada')->nullable()->after('diproses_pada');
        });

        DB::statement("ALTER TABLE pengajuan_kompen MODIFY status
            ENUM('menunggu', 'diterima', 'ditolak', 'dibatalkan', 'kedaluwarsa', 'selesai')
            NOT NULL DEFAULT 'menunggu'");
    }

    public function down(): void
    {
        // Kembalikan baris selesai ke diterima sebelum nilai enum dihapus.
        DB::table('pengajuan_kompen')->where('status', 'selesai')->update([
            'status' => 'diterima',
            'selesai_pada' => null,
        ]);

        DB::statement("ALTER TABLE pengajuan_kompen MODIFY status
            ENUM('menunggu', 'diterima', 'ditolak', 'dibatalkan', 'kedaluwarsa')
            NOT NULL DEFAULT 'menunggu'");

        Schema::table('pengajuan_kompen', function (Blueprint $table) {
            $table->dropColumn('selesai_pada');
        });
    }
};
