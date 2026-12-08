<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Model mahasiswa. */
class Mahasiswa extends Model
{
    protected $table = 'mahasiswa';
    protected $fillable = ['user_id', 'nim', 'nama_mahasiswa', 'kelas_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    /** Jam kompensasi wajib per periode. */
    public function jumlahKompen(): HasMany
    {
        return $this->hasMany(JumlahKompen::class, 'mahasiswa_id');
    }

    /** Sesi pengajuan/pelaksanaan kompensasi. */
    public function kompen(): HasMany
    {
        return $this->hasMany(Kompen::class, 'mahasiswa_id');
    }

    /** Pengajuan ke sesi ruang. */
    public function pengajuan(): HasMany
    {
        return $this->hasMany(PengajuanKompen::class, 'mahasiswa_id');
    }
}