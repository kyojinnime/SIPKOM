<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Import PDF sekarang kumulatif: angka di PDF adalah total sisa seluruh periode.
 * Ledger `jumlah_kompen` tetap menyimpan tambahan per periode, sedangkan
 * `kompen_snapshot` menyimpan angka PDF sebagai bukti/audit.
 *
 * `koreksi_kompen` menampung penyesuaian negatif (PDF lebih kecil dari sistem)
 * dan penanda "selesai tanpa form" untuk mahasiswa yang tidak ada di PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kompen_snapshot', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->nullable()->constrained('riwayat_impor')->nullOnDelete();
            $table->foreignId('mahasiswa_id')->constrained('mahasiswa')->restrictOnDelete();
            $table->foreignId('periode_id')->constrained('periode')->restrictOnDelete();
            $table->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();

            $table->unsignedSmallInteger('pdf_total')->default(0);
            $table->dateTime('dicetak_pada')->nullable();
            $table->unsignedSmallInteger('terlaksana_as_of')->default(0);
            $table->unsignedSmallInteger('assigned_before')->default(0);
            $table->smallInteger('delta')->default(0);
            $table->smallInteger('koreksi')->default(0);

            // naik, tetap, turun, hilang, selesai_tanpa_form, duplikat
            $table->string('status', 30)->default('tetap');
            // aktif (mengubah total) atau rekap (hanya riwayat)
            $table->string('mode', 20)->default('aktif');
            $table->timestamps();

            $table->index(['mahasiswa_id', 'id']);
            $table->index(['periode_id', 'status']);
        });

        Schema::create('koreksi_kompen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mahasiswa_id')->constrained('mahasiswa')->restrictOnDelete();
            $table->foreignId('periode_id')->nullable()->constrained('periode')->nullOnDelete();
            $table->foreignId('import_id')->nullable()->constrained('riwayat_impor')->nullOnDelete();
            $table->smallInteger('jumlah_jam');          // boleh negatif
            $table->string('alasan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('mahasiswa_id');
        });

        Schema::table('jumlah_kompen', function (Blueprint $table) {
            $table->foreignId('kelas_id')->nullable()->after('mahasiswa_id')->constrained('kelas')->nullOnDelete();
            $table->foreignId('import_id')->nullable()->after('periode_id')->constrained('riwayat_impor')->nullOnDelete();
            $table->unsignedSmallInteger('jumlah_kumulatif')->nullable()->after('jumlah_jam');
        });

        Schema::table('riwayat_impor', function (Blueprint $table) {
            $table->string('mode', 20)->default('per_periode')->after('dicetak_pada');
            $table->string('status', 20)->default('diterapkan')->after('mode');
        });
    }

    public function down(): void
    {
        Schema::table('riwayat_impor', function (Blueprint $table) {
            $table->dropColumn(['mode', 'status']);
        });

        Schema::table('jumlah_kompen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kelas_id');
            $table->dropConstrainedForeignId('import_id');
            $table->dropColumn('jumlah_kumulatif');
        });

        Schema::dropIfExists('koreksi_kompen');
        Schema::dropIfExists('kompen_snapshot');
    }
};
