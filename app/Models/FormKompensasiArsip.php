<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Salinan beku isi Form Pelaksanaan Kompensasi. */
class FormKompensasiArsip extends Model
{
    protected $table = 'form_kompensasi_arsip';

    protected $fillable = [
        'mahasiswa_id', 'jumlah_kompen_id', 'snapshot_id',
        'data', 'hash', 'dibuat_pada', 'dibuat_oleh', 'alasan',
    ];

    protected $casts = [
        'data' => 'array',
        'dibuat_pada' => 'datetime',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function jumlahKompen(): BelongsTo
    {
        return $this->belongsTo(JumlahKompen::class, 'jumlah_kompen_id');
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(KompenSnapshot::class, 'snapshot_id');
    }
}
