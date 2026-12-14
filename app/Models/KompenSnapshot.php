<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot satu mahasiswa pada satu import PDF kumulatif.
 * Angka PDF disimpan sebagai bukti; total kewajiban aktif tetap dihitung
 * dari ledger `jumlah_kompen` + `koreksi_kompen`.
 */
class KompenSnapshot extends Model
{
    protected $table = 'kompen_snapshot';

    protected $fillable = [
        'import_id', 'mahasiswa_id', 'periode_id', 'kelas_id',
        'pdf_total', 'dicetak_pada', 'terlaksana_as_of', 'assigned_before',
        'delta', 'koreksi', 'status', 'mode',
    ];

    protected $casts = [
        'dicetak_pada'    => 'datetime',
        'pdf_total'       => 'integer',
        'terlaksana_as_of' => 'integer',
        'assigned_before' => 'integer',
        'delta'           => 'integer',
        'koreksi'         => 'integer',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class, 'periode_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(RiwayatImpor::class, 'import_id');
    }

    /** Snapshot terbaru seorang mahasiswa; null bila data lama belum punya snapshot. */
    public static function terakhir(int $mahasiswaId, string $mode = 'aktif'): ?self
    {
        return static::where('mahasiswa_id', $mahasiswaId)
            ->where('mode', $mode)
            ->orderByDesc('id')
            ->first();
    }

    /** True bila mahasiswa ditandai selesai karena tidak ada di PDF (tanpa form). */
    public function selesaiTanpaForm(): bool
    {
        return $this->status === 'selesai_tanpa_form';
    }
}
