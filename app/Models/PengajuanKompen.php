<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengajuan mahasiswa ke satu sesi ruang kompensasi. */
class PengajuanKompen extends Model
{
    public const MENUNGGU = 'menunggu';
    public const DITERIMA = 'diterima';
    public const DITOLAK = 'ditolak';
    public const DIBATALKAN = 'dibatalkan';
    public const KEDALUWARSA = 'kedaluwarsa';
    public const SELESAI = 'selesai';

    /** Status yang masih memakai slot kuota sesi. */
    public const STATUS_AKTIF = [self::MENUNGGU, self::DITERIMA];

    /** Batas waktu tanggapan pengawas, dalam hari. */
    public const BATAS_HARI = 3;

    private const LABEL = [
        self::MENUNGGU    => 'Menunggu',
        self::DITERIMA    => 'Diterima',
        self::DITOLAK     => 'Ditolak',
        self::DIBATALKAN  => 'Dibatalkan',
        self::KEDALUWARSA => 'Kedaluwarsa',
        self::SELESAI     => 'Selesai di ruang',
    ];

    protected $table = 'pengajuan_kompen';

    protected $fillable = [
        'sesi_ruang_id', 'ruang_id', 'mahasiswa_id', 'status',
        'tanggal_rencana', 'catatan', 'alasan_tolak', 'batas_waktu',
        'diproses_oleh', 'diproses_pada', 'selesai_pada',
    ];

    protected $casts = [
        'tanggal_rencana' => 'date',
        'batas_waktu'     => 'datetime',
        'diproses_pada'   => 'datetime',
        'selesai_pada'    => 'datetime',
    ];

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SesiRuang::class, 'sesi_ruang_id');
    }

    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'ruang_id');
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function diprosesOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    /** Hanya pengajuan yang masih memakai slot kuota. */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereIn('status', self::STATUS_AKTIF);
    }

    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status', self::MENUNGGU);
    }

    /** Pengajuan menunggu yang sudah melewati batas waktu. */
    public function scopeLewatBatas(Builder $query): Builder
    {
        return $query->menunggu()->where('batas_waktu', '<', now());
    }

    public function getLabelStatusAttribute(): string
    {
        return self::LABEL[$this->status] ?? $this->status;
    }

    /** True bila pengajuan sudah tidak bisa diproses lagi. */
    public function getSudahDiprosesAttribute(): bool
    {
        return $this->status !== self::MENUNGGU;
    }
}
