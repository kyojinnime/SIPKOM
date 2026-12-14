<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci baris "selesai tanpa form". Baris 0 yang dibuat karena mahasiswa tidak
 * ada di PDF tidak boleh diedit/dihapus lewat aksi manual; perubahan hanya
 * lewat import berikutnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jumlah_kompen', function (Blueprint $table) {
            $table->boolean('selesai_tanpa_form')->default(false)->after('jumlah_kumulatif');
        });
    }

    public function down(): void
    {
        Schema::table('jumlah_kompen', function (Blueprint $table) {
            $table->dropColumn('selesai_tanpa_form');
        });
    }
};
