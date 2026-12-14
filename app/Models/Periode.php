<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Model periode (tahun ajaran + semester). */
class Periode extends Model
{
    protected $table = 'periode';
    protected $fillable = ['tahun_ajaran', 'semester', 'aktif'];
    protected $casts = ['aktif' => 'boolean'];

    /**
     * Mengambil periode yang sedang aktif, atau null bila belum ada.
     * once(): cukup satu query per request walau label kelas dibaca per baris.
     */
    public static function yangAktif(): ?self
    {
        return once(fn () => static::where('aktif', true)->first());
    }

    /**
     * Periode dari kode semester SIAKAD di footer PDF: tahun mulai + indeks semester.
     * Contoh: 20252 = 2025/2026 genap, 20261 = 2026/2027 ganjil.
     */
    public static function dariKodeSiakad(?string $kode): ?self
    {
        if (!preg_match('/^(\d{4})([12])$/', trim((string) $kode), $m)) {
            return null;
        }

        return static::where('tahun_ajaran', $m[1] . '/' . ((int) $m[1] + 1))
            ->where('semester', (int) $m[2] === 1 ? 'ganjil' : 'genap')
            ->first();
    }

    /** Label ringkas untuk pesan, mis. "Genap 2025/2026". */
    public function label(): string
    {
        return ucfirst($this->semester) . ' ' . $this->tahun_ajaran;
    }

    /** Tahun mulai dari "2026/2027" -> 2026. */
    public function tahunMulai(): int
    {
        return (int) substr($this->tahun_ajaran, 0, 4);
    }

    /** Indeks semester: 1 untuk Ganjil, 2 untuk Genap. */
    public function getSemesterIndex(): int
    {
        return $this->semester === 'ganjil' ? 1 : 2;
    }

    /** True bila periode ini lebih baru dari periode lain (tahun ajaran, lalu semester). */
    public function lebihBaruDari(?self $lain): bool
    {
        if (! $lain) {
            return false;
        }

        $tahun = $this->tahunMulai() <=> $lain->tahunMulai();
        if ($tahun !== 0) {
            return $tahun > 0;
        }

        return $this->getSemesterIndex() > $lain->getSemesterIndex();
    }

    /** True bila periode ini lebih baru dari periode aktif (atau tidak ada periode aktif). */
    public static function lebihBaruDariAktif(self $periode): bool
    {
        $aktif = self::yangAktif();

        return $aktif !== null && $periode->lebihBaruDari($aktif);
    }
}