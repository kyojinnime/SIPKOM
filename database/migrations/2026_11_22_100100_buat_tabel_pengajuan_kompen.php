<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pengajuan mahasiswa ke satu sesi ruang. */
    public function up(): void
    {
        Schema::create('pengajuan_kompen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesi_ruang_id')->constrained('sesi_ruang')->restrictOnDelete();
            $table->foreignId('ruang_id')->constrained('ruang')->restrictOnDelete();
            $table->foreignId('mahasiswa_id')->constrained('mahasiswa')->restrictOnDelete();
            $table->enum('status', ['menunggu', 'diterima', 'ditolak', 'dibatalkan', 'kedaluwarsa'])
                ->default('menunggu');
            $table->date('tanggal_rencana');
            $table->text('catatan')->nullable();
            $table->string('alasan_tolak', 255)->nullable();
            $table->timestamp('batas_waktu')->index();
            $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diproses_pada')->nullable();
            $table->timestamps();

            $table->index(['sesi_ruang_id', 'status']);
            $table->index(['mahasiswa_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_kompen');
    }
};
