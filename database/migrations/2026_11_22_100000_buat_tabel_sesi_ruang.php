<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sesi pembukaan ruang. Satu baris = satu kali pengawas membuka ruang.
     * Kuota disimpan sebagai snapshot agar perubahan kuota ruang tidak
     * mengubah hitungan sesi yang sedang berjalan.
     */
    public function up(): void
    {
        Schema::create('sesi_ruang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ruang_id')->constrained('ruang')->restrictOnDelete();
            $table->unsignedInteger('kuota');
            $table->timestamp('dibuka_pada');
            $table->timestamp('ditutup_pada')->nullable()->index();
            $table->foreignId('dibuka_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ditutup_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ruang_id', 'ditutup_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sesi_ruang');
    }
};
