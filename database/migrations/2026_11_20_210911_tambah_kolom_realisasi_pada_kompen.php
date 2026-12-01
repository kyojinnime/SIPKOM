<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tambah kolom pendukung realisasi jam oleh pengawas. */
    public function up(): void
    {
        Schema::table('kompen', function (Blueprint $table) {
            // Teks bebas: pekerjaan yang dikerjakan mahasiswa (dipakai di riwayat dan laporan)
            $table->string('kegiatan', 255)->nullable()->after('dokumentasi');

            // Akun yang mencatat (pengawas atau admin); null bila akunnya dihapus
            $table->foreignId('dicatat_oleh')->nullable()->after('kegiatan')
                ->constrained('users')->nullOnDelete();

            // Satu pencatatan = satu kelompok. Bila jam dipecah lintas periode,
            // semua barisnya memakai kelompok_id yang sama.
            $table->char('kelompok_id', 36)->nullable()->after('dicatat_oleh')->index();
        });
    }

    /** Kembalikan ke bentuk semula. */
    public function down(): void
    {
        Schema::table('kompen', function (Blueprint $table) {
            // Urutan: lepas foreign key dan indeks dulu, baru hapus kolom
            $table->dropForeign(['dicatat_oleh']);
            $table->dropIndex(['kelompok_id']);
            $table->dropColumn(['kegiatan', 'dicatat_oleh', 'kelompok_id']);
        });
    }
};