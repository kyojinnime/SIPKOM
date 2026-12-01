<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto bukti satu pencatatan realisasi kompensasi. */
class KompenBukti extends Model
{
    protected $table = 'kompen_bukti';

    protected $fillable = ['kelompok_id', 'jalur', 'nama_asli', 'ukuran', 'diunggah_oleh'];

    /** Akun pengunggah (bisa kosong bila akunnya sudah dihapus). */
    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }
}