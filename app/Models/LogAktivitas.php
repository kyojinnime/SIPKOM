<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Jejak audit: siapa mengubah apa, kapan, nilai lama dan baru. */
class LogAktivitas extends Model
{
    /** Nama aksi yang dibaca manusia; kode yang belum terdaftar dirapikan otomatis. */
    private const LABEL_AKSI = [
        'profil_perbarui'          => 'Profil diperbarui',
        'profil_foto'              => 'Foto profil diunggah',
        'profil_foto_hapus'        => 'Foto profil dihapus',
        'sesi_buka'                => 'Sesi ruang dibuka',
        'sesi_tutup'               => 'Sesi ruang ditutup',
        'pengajuan_ajukan'         => 'Pengajuan diajukan',
        'pengajuan_batal'          => 'Pengajuan dibatalkan',
        'pengajuan_terima'         => 'Pengajuan diterima',
        'pengajuan_tolak'          => 'Pengajuan ditolak',
        'pengajuan_selesai'        => 'Pengajuan selesai',
        'pengajuan_kedaluwarsa'    => 'Pengajuan kedaluwarsa',
        'realisasi_tambah'         => 'Realisasi ditambahkan',
        'realisasi_ubah'           => 'Realisasi diubah',
        'realisasi_hapus'          => 'Realisasi dihapus',
        'ruang_tambah'             => 'Ruang ditambahkan',
        'ruang_ubah'               => 'Ruang diubah',
        'ruang_toggle'             => 'Status ruang diubah',
        'ruang_tutup'              => 'Ruang ditutup otomatis',
        'prodi_tambah'             => 'Program studi ditambahkan',
        'prodi_ubah'               => 'Program studi diubah',
        'prodi_hapus'              => 'Program studi dihapus',
        'kelas_tambah'             => 'Kelas ditambahkan',
        'kelas_ubah'               => 'Kelas diubah',
        'kelas_hapus'              => 'Kelas dihapus',
        'periode_tambah'           => 'Periode ditambahkan',
        'periode_ubah'             => 'Periode diubah',
        'periode_aktif'            => 'Periode diaktifkan',
        'periode_hapus'            => 'Periode dihapus',
        'akun_tambah'              => 'Akun ditambahkan',
        'akun_ubah'                => 'Akun diubah',
        'akun_toggle'              => 'Status akun diubah',
        'akun_reset'               => 'Password direset',
        'akun_hapus'               => 'Akun dihapus',
        'reset_password_mahasiswa' => 'Password mahasiswa direset',
        'ubah_jam'                 => 'Jam kompensasi diubah',
        'kewajiban_aktifkan'       => 'Kewajiban diaktifkan',
        'kewajiban_tambah'         => 'Kewajiban ditambahkan',
        'kewajiban_hapus'          => 'Kewajiban dihapus',
        'mahasiswa_tambah_manual'  => 'Mahasiswa ditambahkan manual',
        'impor_pdf'                => 'Import PDF disimpan',
        'impor_pindah_kelas'       => 'Import: pindah kelas',
        'impor_aktifkan_kembali'   => 'Import: kewajiban diaktifkan',
        'impor_ubah_jam'           => 'Import: jam diubah',
        'impor_turunkan_jam'       => 'Import: jam diturunkan',
        'impor_koreksi_jam'        => 'Import: koreksi jam',
        'impor_selesai_tanpa_form' => 'Import: selesai tanpa form',
        'batal_kewajiban'          => 'Kewajiban dibatalkan',
        'pesan_dibaca'             => 'Pesan ditandai dibaca',
        'pesan_dibaca_semua'       => 'Semua pesan ditandai dibaca',
        'unduh_laporan_kompensasi' => 'Unduh laporan kompensasi',
        'unduh_rekap_sisa'         => 'Unduh rekap sisa',
    ];

    /** Nama kelas subjek dalam bahasa halaman. */
    private const LABEL_SUBJEK = [
        'Prodi'               => 'Program Studi',
        'Kelas'               => 'Kelas',
        'Periode'             => 'Periode',
        'User'                => 'Akun',
        'DosenWali'           => 'Dosen Wali',
        'JumlahKompen'        => 'Kewajiban Kompen',
        'PengajuanKompen'     => 'Pengajuan',
        'Kompen'              => 'Realisasi',
        'SesiRuang'           => 'Sesi Ruang',
        'RiwayatImpor'        => 'Riwayat Impor',
        'PesanKonsultasi'     => 'Pesan',
        'PenugasanDosenWali'  => 'Penugasan Dosen',
        'PenugasanTertunda'   => 'Penugasan Tertunda',
        'KompenBukti'         => 'Bukti Kompen',
    ];

    /** Nama kolom JSON dalam bahasa halaman. */
    private const LABEL_KOLOM = [
        'nama_prodi'        => 'Program studi',
        'nama_ruang'        => 'Nama ruang',
        'nama_kelas'        => 'Kelas',
        'angkatan'          => 'Angkatan',
        'prodi_id'          => 'Program studi',
        'pengawas_id'       => 'Pengawas',
        'pengawas_kedua_id' => 'Pengawas kedua',
        'dosen_wali_id'     => 'Dosen wali',
        'tahun_ajaran'      => 'Tahun ajaran',
        'semester'          => 'Semester',
        'aktif'             => 'Aktif',
        'status_tersedia'   => 'Status buka',
        'kuota'             => 'Kuota',
        'jenis_pekerjaan'   => 'Jenis pekerjaan',
        'deskripsi'         => 'Deskripsi',
        'foto'              => 'Foto',
        'nama'              => 'Nama',
        'email'             => 'Email',
        'nip'               => 'NIP',
        'nim'               => 'NIM',
        'role'              => 'Peran',
        'oleh_role'         => 'Oleh peran',
        'is_active'         => 'Status akun',
        'jumlah_penugasan'  => 'Penugasan dilepas',
        'dipulihkan'        => 'Penugasan dipulihkan',
        'tipe'              => 'Jenis akun',
        'jam'               => 'Jam',
        'jumlah_jam'        => 'Jumlah jam',
        'jam_terlaksana'    => 'Jam terlaksana',
        'alokasi'           => 'Alokasi',
        'tanggal'           => 'Tanggal',
        'ruang_id'          => 'Ruang',
        'kelas_id'          => 'Kelas',
        'periode_id'        => 'Periode',
        'import_id'         => 'Riwayat impor',
        'pengajuan_id'      => 'Pengajuan',
        'kelompok_id'       => 'Kelompok',
        'jumlah_bukti'      => 'Jumlah bukti',
        'mahasiswa_id'      => 'Mahasiswa',
        'diproses_oleh'     => 'Diproses oleh',
        'sesi_id'           => 'Sesi',
        'alasan'            => 'Alasan',
        'otomatis'          => 'Otomatis',
        'oleh_mahasiswa'    => 'Oleh mahasiswa',
        'sesi_ditutup'      => 'Sesi ditutup',
        'baru'              => 'Baru',
        'diubah'            => 'Diubah',
        'ditolak'           => 'Ditolak',
        'dilewati_pengguna' => 'Dilewati pengimpor',
        'dinolkan'          => 'Dinolkan',
        'disimpan'          => 'Disimpan',
        'mhs_baru'          => 'Mahasiswa baru',
        'akun_baru'         => 'Akun baru',
        'diaktifkan'        => 'Diaktifkan',
        'kelas_baru'        => 'Kelas baru',
        'tidak_berubah'     => 'Tidak berubah',
        'status'            => 'Status',
        'mode'              => 'Mode',
        'total_pdf'         => 'Total PDF',
        'sisa'              => 'Sisa',
        'koreksi'           => 'Koreksi',
        'jumlah'            => 'Jumlah',
    ];

    /** Nilai peran/jenis akun dalam bahasa halaman. */
    private const LABEL_PERAN = [
        'admin'      => 'Admin',
        'pengawas'   => 'Pengawas',
        'dosen_wali' => 'Dosen Wali',
        'dosen'      => 'Dosen',
        'mahasiswa'  => 'Mahasiswa',
    ];

    protected $table = 'log_aktivitas';

    protected $fillable = ['user_id', 'aksi', 'subjek_tipe', 'subjek_id', 'nilai_lama', 'nilai_baru'];

    /** Kolom JSON otomatis menjadi array saat dibaca dan JSON saat disimpan. */
    protected function casts(): array
    {
        return ['nilai_lama' => 'array', 'nilai_baru' => 'array'];
    }

    /** Pelaku aksi (bisa kosong bila akunnya sudah dihapus). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Label aksi untuk ditampilkan, mis. "realisasi_tambah" -> "Realisasi ditambahkan". */
    public static function labelAksi(?string $aksi): string
    {
        if ($aksi === null || $aksi === '') {
            return '—';
        }

        return self::LABEL_AKSI[$aksi] ?? Str::headline($aksi);
    }

    /** Warna lencana aksi: tambah (hijau), ubah (kuning), hapus (merah), lain (abu). */
    public static function nadaAksi(?string $aksi): string
    {
        $aksi = (string) $aksi;

        return match (true) {
            Str::contains($aksi, ['hapus', 'tolak', 'batal', 'kedaluwarsa', 'tutup']) => 'hapus',
            Str::contains($aksi, ['tambah', 'terima', 'aktifkan', 'periode_aktif', 'selesai', 'buka', 'impor_pdf']) => 'tambah',
            Str::contains($aksi, ['ubah', 'toggle', 'reset', 'turunkan', 'pindah', 'perbarui']) => 'ubah',
            default => 'lain',
        };
    }

    /** Nama subjek dari nama kelas PHP, mis. App\Models\Kompen -> Realisasi. */
    public static function labelSubjek(?string $tipe): string
    {
        if ($tipe === null || $tipe === '') {
            return '—';
        }

        $kelas = class_basename($tipe);

        return self::LABEL_SUBJEK[$kelas] ?? Str::headline($kelas);
    }

    /** Label kolom JSON, mis. "nama_prodi" -> "Program studi". */
    public static function labelKolom(string $kunci): string
    {
        return self::LABEL_KOLOM[$kunci] ?? Str::headline($kunci);
    }

    /** Label peran akun, mis. "dosen_wali" -> "Dosen Wali". */
    public static function labelPeran(?string $peran): string
    {
        if ($peran === null || $peran === '') {
            return '—';
        }

        return self::LABEL_PERAN[$peran] ?? Str::headline($peran);
    }

    /** Nilai JSON menjadi teks pendek yang bisa dibaca. */
    public static function nilaiTeks(mixed $nilai, ?string $kunci = null): string
    {
        if ($nilai === null || $nilai === '') {
            return '—';
        }

        if (is_bool($nilai)) {
            return $nilai ? 'Ya' : 'Tidak';
        }

        if (is_array($nilai)) {
            if ($kunci === 'alokasi') {
                $jam = collect($nilai)->sum(fn ($n) => (int) (is_array($n) ? ($n['jam'] ?? 0) : 0));

                return $jam > 0 ? $jam.' jam' : count($nilai).' data';
            }

            if (array_is_list($nilai) && collect($nilai)->every(fn ($n) => ! is_array($n))) {
                return implode(', ', array_map(fn ($n) => self::nilaiTeks($n), $nilai));
            }

            return count($nilai).' data';
        }

        if ($kunci === 'foto') {
            return basename((string) $nilai);
        }

        if ($kunci === 'semester') {
            return Str::ucfirst((string) $nilai);
        }

        if (in_array($kunci, ['role', 'tipe', 'oleh_role'], true)) {
            return self::labelPeran((string) $nilai);
        }

        if ($kunci === 'tanggal' && strtotime((string) $nilai)) {
            return date('d/m/Y', strtotime((string) $nilai));
        }

        $teks = (string) $nilai;

        // Nilai panjang ditampilkan utuh di panel rincian; pemotongan dilakukan
        // oleh tata letak (wrap), bukan di sini, supaya bukti audit tidak hilang.
        return $teks;
    }

    /**
     * Daftar kolom yang benar-benar berubah pada satu baris log.
     * Kolom yang nilainya sama di lama dan baru tidak ditampilkan.
     *
     * @return array<int, array{kunci: string, lama: mixed, baru: mixed, adaLama: bool, adaBaru: bool}>
     */
    public function perubahan(): array
    {
        $lama = $this->nilai_lama ?? [];
        $baru = $this->nilai_baru ?? [];
        $hasil = [];

        foreach (array_unique([...array_keys($lama), ...array_keys($baru)]) as $kunci) {
            $adaLama = array_key_exists($kunci, $lama);
            $adaBaru = array_key_exists($kunci, $baru);
            $nilaiLama = $lama[$kunci] ?? null;
            $nilaiBaru = $baru[$kunci] ?? null;

            if ($adaLama && $adaBaru && $nilaiLama === $nilaiBaru) {
                continue;
            }

            $hasil[] = [
                'kunci'    => $kunci,
                'lama'     => $nilaiLama,
                'baru'     => $nilaiBaru,
                'adaLama'  => $adaLama,
                'adaBaru'  => $adaBaru,
            ];
        }

        return $hasil;
    }

    /**
     * Pintasan untuk mencatat satu aksi.
     * Contoh: LogAktivitas::catat('ubah_jam', $jumlahKompen, ['jam' => 16], ['jam' => 20]);
     * Pelaku diambil dari akun yang sedang login (kosong bila dijalankan dari tinker atau scheduler).
     */
    public static function catat(string $aksi, ?Model $subjek = null, ?array $lama = null, ?array $baru = null): self
    {
        return static::create([
            'user_id'     => Auth::id(),
            'aksi'        => $aksi,
            'subjek_tipe' => $subjek ? $subjek::class : null,
            'subjek_id'   => $subjek?->getKey(),
            'nilai_lama'  => $lama,
            'nilai_baru'  => $baru,
        ]);
    }
}