<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perbaikan hasil UAT:
     * 1. mulai_dihitung_id: id realisasi terakhir saat satu baris kewajiban diaktifkan kembali.
     *    Realisasi dengan id lebih kecil (sebelum aktivasi) tidak dihitung, sehingga jam lama
     *    tidak langsung menghabiskan jam baru. Dipakai id, bukan waktu, karena waktu
     *    berpresisi detik dan bisa salah urut untuk realisasi pada detik yang sama.
     * 2. penugasan_tertunda: penugasan dosen wali yang dilepas ketika akunnya dinonaktifkan,
     *    supaya kelasnya muncul sebagai "tanpa dosen wali" dan bisa dipulihkan saat akun aktif lagi.
     * 3. NIP pengawas unik di tabelnya sendiri (NIP orang tetap berbeda-beda).
     */
    public function up(): void
    {
        Schema::table('jumlah_kompen', function (Blueprint $table) {
            $table->unsignedBigInteger('mulai_dihitung_id')->nullable()->after('alasan_batal');
        });

        Schema::create('penugasan_tertunda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dosen_wali_id')->constrained('dosen_wali')->cascadeOnDelete();
            $table->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
            $table->foreignId('periode_id')->constrained('periode')->cascadeOnDelete();
            $table->timestamps();

            // Satu penugasan hanya disimpan sekali per kelas per periode
            $table->unique(['kelas_id', 'periode_id']);
        });

        Schema::table('pengawas', function (Blueprint $table) {
            // NIP kosong (null) boleh berulang di MySQL; hanya NIP terisi yang harus unik.
            $table->unique('nip');
        });
    }

    public function down(): void
    {
        Schema::table('pengawas', function (Blueprint $table) {
            $table->dropUnique(['nip']);
        });

        Schema::dropIfExists('penugasan_tertunda');

        Schema::table('jumlah_kompen', function (Blueprint $table) {
            $table->dropColumn('mulai_dihitung_id');
        });
    }
};
