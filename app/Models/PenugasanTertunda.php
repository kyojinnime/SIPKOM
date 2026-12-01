<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan dosen wali yang dilepas karena akunnya dinonaktifkan.
 * Dipulihkan hanya ke kelas yang belum punya dosen wali lagi.
 */
class PenugasanTertunda extends Model
{
    protected $table = 'penugasan_tertunda';

    protected $fillable = ['dosen_wali_id', 'kelas_id', 'periode_id'];

    public function dosenWali(): BelongsTo
    {
        return $this->belongsTo(DosenWali::class);
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }
}
