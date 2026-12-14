<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salinan beku Form Pelaksanaan Kompensasi saat mahasiswa selesai.
 * Form yang sudah pernah sah tidak boleh hilang karena kewajiban dibatalkan,
 * diimpor ulang, atau jamnya diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_kompensasi_arsip', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mahasiswa_id')->constrained('mahasiswa')->restrictOnDelete();
            $table->foreignId('jumlah_kompen_id')->nullable()->constrained('jumlah_kompen')->nullOnDelete();
            $table->foreignId('snapshot_id')->nullable()->constrained('kompen_snapshot')->nullOnDelete();

            $table->json('data');
            $table->char('hash', 64);
            $table->dateTime('dibuat_pada')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alasan', 100)->nullable();
            $table->timestamps();

            // Isi yang sama tidak disimpan dua kali.
            $table->unique(['mahasiswa_id', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_kompensasi_arsip');
    }
};
