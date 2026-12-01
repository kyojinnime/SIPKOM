<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Foto bukti realisasi (2 sampai 4 per pencatatan). */
    public function up(): void
    {
        Schema::create('kompen_bukti', function (Blueprint $table) {
            $table->id();

            // Terikat ke kelompok pencatatan, bukan ke satu baris kompen,
            // supaya pencatatan yang dipecah antar periode tetap punya satu set foto
            $table->char('kelompok_id', 36)->index();

            // Lokasi file di disk privat (nama acak), bukan URL publik
            $table->string('jalur');
            $table->string('nama_asli', 150);
            $table->unsignedInteger('ukuran'); // dalam byte

            // Pengunggah; null bila akunnya dihapus
            $table->foreignId('diunggah_oleh')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kompen_bukti');
    }
};