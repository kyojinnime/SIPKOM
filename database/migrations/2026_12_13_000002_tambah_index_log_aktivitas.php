<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Halaman Log Aktivitas menyaring dan mengurutkan berdasarkan waktu, aksi, dan pelaku.
 * Tanpa index, setiap halaman memindai seluruh tabel dan menyortirnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('log_aktivitas', function (Blueprint $table) {
            $table->index('created_at');
            $table->index(['aksi', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('log_aktivitas', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['aksi', 'created_at']);
            $table->dropIndex(['user_id', 'created_at']);
        });
    }
};
