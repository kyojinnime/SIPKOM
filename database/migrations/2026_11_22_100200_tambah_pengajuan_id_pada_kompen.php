<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Hubungkan realisasi ke pengajuan yang diterima. Baris lama tetap boleh kosong. */
    public function up(): void
    {
        Schema::table('kompen', function (Blueprint $table) {
            $table->foreignId('pengajuan_id')->nullable()->after('kelompok_id')
                ->constrained('pengajuan_kompen')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('kompen', function (Blueprint $table) {
            $table->dropForeign(['pengajuan_id']);
            $table->dropColumn('pengajuan_id');
        });
    }
};
