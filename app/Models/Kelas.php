<?php

namespace App\Models;

use App\Services\SemesterHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Model kelas = satu angkatan dalam satu prodi, dengan satu dosen wali tetap. */
class Kelas extends Model
{
    /** Status kelas pada satu periode. Kelas belum mulai tidak boleh dihitung aktif. */
    public const STATUS_BELUM = 'belum';
    public const STATUS_AKTIF = 'aktif';
    public const STATUS_LULUS = 'lulus';

    protected $table = 'kelas';
    protected $fillable = ['prodi_id', 'angkatan', 'nama_kelas'];

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class);
    }

    public function penugasan(): HasMany
    {
        return $this->hasMany(PenugasanDosenWali::class, 'kelas_id');
    }

    public function mahasiswa(): HasMany
    {
        return $this->hasMany(Mahasiswa::class, 'kelas_id');
    }

    /**
     * Semester saat ini, dihitung dari angkatan dan periode aktif sesuai dokumen.
     * Rumus: (tahun mulai tahun ajaran - angkatan) * 2 + (1 untuk ganjil, 2 untuk genap)
     */
    public function getSemesterAttribute(): int
    {
        $periode = Periode::yangAktif();

        // Fallback jika belum ada periode
        return $periode ? $this->semesterPada($periode) : 1;
    }

    /**
     * Semester tampil pada periode tertentu, dibatasi 1..14 dan tidak melewati
     * batas jenjang. Kelas yang sudah lulus tetap memakai nomor semester terakhirnya
     * (D3 = 6, D4 = 8), bukan 9 atau 10 yang tidak pernah ada.
     */
    public function semesterPada(Periode $periode): int
    {
        return min(
            self::batasSemester($this->prodi?->nama_prodi),
            SemesterHelper::hitungTampil($this->angkatan, $periode)
        );
    }

    /**
     * Status kelas pada periode: belum mulai (angkatan sesudah periode),
     * aktif (masih menempuh semester), atau lulus (melewati batas jenjang).
     * Penting: semester mentah 0 berarti kelas belum ada, bukan semester 1.
     */
    public function statusPada(Periode $periode): string
    {
        $semester = SemesterHelper::hitung($this->angkatan, $periode);

        if ($semester < 1) {
            return self::STATUS_BELUM;
        }

        return $semester > self::batasSemester($this->prodi?->nama_prodi)
            ? self::STATUS_LULUS
            : self::STATUS_AKTIF;
    }

    /** Kelas belum mulai pada periode ini (mis. angkatan tahun depan). */
    public function belumMulaiPada(Periode $periode): bool
    {
        return $this->statusPada($periode) === self::STATUS_BELUM;
    }

    /** Kelas sudah menempuh semester melebihi batas jenjangnya (D3 = 6, lainnya = 8). */
    public function sudahLulusPada(Periode $periode): bool
    {
        return $this->statusPada($periode) === self::STATUS_LULUS;
    }

    /** Batas semester per jenjang, dibaca dari awalan nama prodi. */
    public static function batasSemester(?string $namaProdi): int
    {
        return $namaProdi && preg_match('/^\s*D\s*-?\s*3\b/i', $namaProdi) ? 6 : 8;
    }

    /** Label untuk dropdown/tabel, mis. "Semester 3A - D3 Teknik Informatika". */
    public function getLabelAttribute(): string
    {
        return $this->labelPada(Periode::yangAktif());
    }

    /**
     * Label memakai semester pada periode yang dipilih. Dipakai halaman yang bisa
     * membuka periode lama supaya nama kelas tidak mengikuti periode aktif.
     */
    public function labelPada(?Periode $periode): string
    {
        $semester = $periode ? $this->semesterPada($periode) : $this->semester;

        return $semester . $this->nama_kelas . ' - ' . ($this->prodi->nama_prodi ?? '-');
    }

    /**
     * Kelas yang punya kewajiban kompen aktif pada periode ini, siap dipakai dropdown.
     * Kelas yang semua kewajibannya dibatalkan tidak ikut.
     *
     * @return Collection<int, string>
     */
    public static function pilihanBerkompen(Periode $periode): Collection
    {
        return static::with('prodi')
            ->whereHas('mahasiswa.jumlahKompen', fn ($q) => $q
                ->where('periode_id', $periode->id)
                ->whereNull('dibatalkan_pada'))
            ->orderByDesc('angkatan')
            ->orderBy('nama_kelas')
            ->get()
            ->mapWithKeys(fn (self $k) => [$k->id => $k->label]);
    }
}