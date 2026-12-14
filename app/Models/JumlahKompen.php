<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Model jam kompensasi wajib per mahasiswa per periode. */
class JumlahKompen extends Model
{
    protected $table = 'jumlah_kompen';

    protected $fillable = [
        'mahasiswa_id', 'kelas_id', 'periode_id', 'import_id',
        'jumlah_jam', 'jumlah_kumulatif', 'keterangan', 'selesai_tanpa_form',
        'dibatalkan_pada', 'alasan_batal', 'mulai_dihitung_id',
    ];

    /**
     * dibatalkan_pada menjadi tanggal (Carbon); kosong = kewajiban masih berlaku.
     * mulai_dihitung_id: id realisasi terakhir saat baris ini diaktifkan kembali.
     * Realisasi dengan id lebih kecil (sebelum aktivasi) tidak dihitung untuk baris ini.
     */
    protected $casts = [
        'dibatalkan_pada' => 'datetime',
        'mulai_dihitung_id' => 'integer',
        'selesai_tanpa_form' => 'boolean',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class, 'periode_id');
    }

    public function kompen(): HasMany
    {
        return $this->hasMany(Kompen::class, 'jumlah_kompen_id');
    }

    /**
     * Aktifkan kembali kewajiban yang dibatalkan sebagai kewajiban baru.
     * Realisasi sebelum aktivasi diabaikan lewat mulai_dihitung_id, sama seperti
     * aktivasi manual di halaman Data Kompen.
     */
    public function aktifkanKembali(int $jam, ?string $keterangan = null): void
    {
        $idTerakhir = (int) (Kompen::where('mahasiswa_id', $this->mahasiswa_id)->max('id') ?? 0);

        $this->jumlah_jam = $jam;
        $this->keterangan = $keterangan;
        $this->dibatalkan_pada = null;
        $this->alasan_batal = null;
        $this->mulai_dihitung_id = $idTerakhir ?: null;
        $this->save();
    }

    /**
     * Menambahkan kolom virtual jam_terlaksana = total jam sesi yang selesai
     * DAN sudah divalidasi pengawas. Sesi yang di-soft-delete tidak ikut dihitung.
     */
    public function scopeDenganJamTerlaksana(Builder $query): Builder
    {
        return $query->withSum(
            ['kompen as jam_terlaksana' => fn ($k) => $k
                ->where('status', 'selesai')
                ->whereNotNull('divalidasi_pada')
                // Realisasi sebelum baris ini diaktifkan kembali tidak ikut dihitung
                ->where(fn ($w) => $w
                    ->whereNull('jumlah_kompen.mulai_dihitung_id')
                    ->orWhereColumn('kompen.id', '>', 'jumlah_kompen.mulai_dihitung_id'))],
            'jumlah_jam_pelaksanaan'
        );
    }

    /** Sisa jam = jam wajib - jam terlaksana, tidak pernah negatif. */
    public function getSisaJamAttribute(): int
    {
        return max(0, (int) $this->jumlah_jam - (int) ($this->jam_terlaksana ?? 0));
    }

    /** True bila seluruh jam wajib sudah terpenuhi. */
    public function getSelesaiAttribute(): bool
    {
        return $this->sisa_jam === 0;
    }
}
