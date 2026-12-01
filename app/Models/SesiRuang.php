<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu sesi pembukaan ruang. Kuota disimpan sebagai snapshot saat dibuka. */
class SesiRuang extends Model
{
    protected $table = 'sesi_ruang';

    protected $fillable = [
        'ruang_id', 'kuota', 'dibuka_pada', 'ditutup_pada',
        'dibuka_oleh', 'ditutup_oleh',
    ];

    protected $casts = [
        'dibuka_pada'  => 'datetime',
        'ditutup_pada' => 'datetime',
        'kuota'        => 'integer',
    ];

    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'ruang_id');
    }

    public function dibukaOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuka_oleh');
    }

    public function ditutupOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }

    public function pengajuan(): HasMany
    {
        return $this->hasMany(PengajuanKompen::class, 'sesi_ruang_id');
    }

    /** Pengajuan yang masih memakai slot kuota (menunggu + diterima). */
    public function pengajuanAktif(): HasMany
    {
        return $this->pengajuan()->whereIn('status', PengajuanKompen::STATUS_AKTIF);
    }

    /** Sesi yang belum ditutup. */
    public function scopeTerbuka(Builder $query): Builder
    {
        return $query->whereNull('ditutup_pada');
    }

    /** Sesi masih menerima pengajuan baru. */
    public function getMasihTerbukaAttribute(): bool
    {
        return $this->ditutup_pada === null;
    }
}
