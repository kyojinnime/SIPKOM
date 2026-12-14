<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penyesuaian kewajiban (boleh negatif). Dipakai saat PDF kumulatif lebih kecil dari sistem. */
class KoreksiKompen extends Model
{
    protected $table = 'koreksi_kompen';

    protected $fillable = [
        'mahasiswa_id', 'periode_id', 'import_id', 'jumlah_jam', 'alasan', 'created_by',
    ];

    protected $casts = [
        'jumlah_jam' => 'integer',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class, 'periode_id');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(RiwayatImpor::class, 'import_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
