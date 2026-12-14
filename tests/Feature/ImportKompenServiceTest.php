<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\PenugasanDosenWali;
use App\Models\Prodi;
use App\Models\RiwayatImpor;
use App\Models\User;
use App\Services\Impor\ImportKompenService;
use App\Services\Impor\PdfSiakadParser;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Penyimpanan hasil import: data benar, tidak ganda, tidak mereset password, aturan tanggal cetak dan jam terlaksana. */
class ImportKompenServiceTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private const BERKAS = 'tests/Fixtures/sintetis-1.pdf';

    /** Data dasar + hasil baca PDF sintetis. Fixture hilang = tes gagal, bukan dilewati. */
    private function siapkan(): array
    {
        $this->assertFileExists(base_path(self::BERKAS), 'Jalankan php tests/Fixtures/buat-fixture.php');

        $periode = $this->buatPeriode('2025/2026', 'genap', true);
        Prodi::forceCreate(['nama_prodi' => 'D4 Rekayasa Perangkat Lunak']);
        $admin = $this->buatAkun('admin', 'admin_uji');
        $rina = $this->buatDosen('Rina Kartika', 'rina_uji');
        $hasil = app(PdfSiakadParser::class)->parse(base_path(self::BERKAS));

        return [$periode, $admin, $rina, $hasil];
    }

    public function test_import_membuat_kelas_mahasiswa_akun_dan_jam_wajib(): void
    {
        [$periode, $admin, $rina, $hasil] = $this->siapkan();

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1');

        $this->assertSame(10, $r['total']['disimpan']);
        $this->assertSame(0, $r['total']['ditolak']);
        $this->assertSame(199, $r['total']['jam']);
        $this->assertSame(2, Kelas::count());
        $this->assertSame(10, Mahasiswa::count());
        $this->assertSame(10, User::where('role', 'mahasiswa')->count());
        $this->assertSame(199, (int) JumlahKompen::where('periode_id', $periode->id)->sum('jumlah_jam'));

        // Dosen wali terdaftar (nama cocok tanpa gelar) otomatis tertaut ke kedua kelas
        $this->assertSame(2, PenugasanDosenWali::where('dosen_wali_id', $rina->id)->where('periode_id', $periode->id)->count());
        $this->assertSame(2, RiwayatImpor::count());
    }

    public function test_import_ulang_tidak_menggandakan_data_dan_tidak_mereset_password(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();
        $layanan = app(ImportKompenService::class);
        $layanan->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1');

        // Satu mahasiswa sudah mengganti password awalnya
        $akun = User::where('username', '6399990003')->first();
        $akun->update(['must_change_password' => false]);

        $r = $layanan->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1');   // file yang sama

        // File identik yang sudah diterapkan tidak diproses ulang.
        $this->assertSame(['sudah_diimpor', 'sudah_diimpor'], array_column($r['blok'], 'status'));
        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(0, $r['total']['akun_baru']);
        $this->assertSame(2, RiwayatImpor::count());
        $this->assertSame(10, Mahasiswa::count());
        $this->assertSame(10, User::where('role', 'mahasiswa')->count());
        $this->assertFalse((bool) $akun->fresh()->must_change_password);        // tidak direset
    }

    public function test_file_lebih_lama_ditolak_untuk_dosen_wali_dan_butuh_centang_timpa_untuk_admin(): void
    {
        [$periode, $admin, $rina, $hasil] = $this->siapkan();
        $layanan = app(ImportKompenService::class);
        $layanan->simpan($hasil, $periode, $admin, 'baru.pdf', 'hash-baru');   // dicetak 17 April 2026

        $lama = $hasil;
        $lama['meta']['dicetak_pada'] = Carbon::create(2026, 3, 1, 10, 0, 0, 'Asia/Jakarta');

        // Dosen wali: kedua blok ditolak, tidak ada yang tersimpan
        $r = $layanan->simpan($lama, $periode, $rina->user, 'lama.pdf', 'hash-lama');
        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(['ditolak', 'ditolak'], array_column($r['blok'], 'status'));

        // Admin tanpa centang "timpa": dilewati. Dengan centang untuk kedua blok: disimpan.
        $r = $layanan->simpan($lama, $periode, $admin, 'lama.pdf', 'hash-lama');
        $this->assertSame(['dilewati', 'dilewati'], array_column($r['blok'], 'status'));

        $r = $layanan->simpan($lama, $periode, $admin, 'lama.pdf', 'hash-lama', [0, 1]);
        $this->assertSame(10, $r['total']['disimpan']);
    }

    public function test_nim_ganda_antar_blok_ditolak_semua(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();

        // Salin satu baris ke blok lain: NIM yang sama muncul di dua kelas.
        $hasil['blok'][1]['baris'][] = $hasil['blok'][0]['baris'][0];

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1');

        $this->assertSame(2, $r['total']['ditolak']);
        $this->assertSame(9, $r['total']['disimpan']);
        $alasan = array_column($r['galat'], 'alasan');
        $this->assertCount(2, array_filter($alasan, fn ($a) => str_contains($a, 'lebih dari sekali')));
    }

    public function test_nilai_a_berbeda_dengan_total_sia_ditolak(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();

        $hasil['blok'][0]['baris'][0]['total_sia'] = $hasil['blok'][0]['baris'][0]['a'] + 1;

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1');

        $this->assertSame(1, $r['total']['ditolak']);
        $this->assertSame(9, $r['total']['disimpan']);
        $this->assertStringContainsString('Total SIA', $r['galat'][0]['alasan']);
    }

    public function test_periode_tidak_cocok_menolak_semua_baris(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();
        $lain = $this->buatPeriode('2026/2027', 'ganjil', false);

        $r = app(ImportKompenService::class)->simpan($hasil, $lain, $admin, 'uji.pdf', 'hash1');

        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(['ditolak', 'ditolak'], array_column($r['blok'], 'status'));
        $this->assertSame(0, Kelas::count());
    }

    public function test_nama_master_tidak_ditimpa_nama_dari_pdf(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();
        $layanan = app(ImportKompenService::class);
        $layanan->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1');

        $nim = $hasil['blok'][0]['baris'][0]['nim'];
        $mhs = Mahasiswa::where('nim', $nim)->first();
        $mhs->update(['nama_mahasiswa' => 'Nama Master']);

        $hasil['blok'][0]['baris'][0]['nama'] = 'Nama PDF';
        $hasil['meta']['dicetak_pada'] = Carbon::create(2026, 5, 1, 10, 0, 0, 'Asia/Jakarta');

        $layanan->simpan($hasil, $periode, $admin, 'uji2.pdf', 'hash2');

        $this->assertSame('Nama Master', $mhs->fresh()->nama_mahasiswa);
    }

    public function test_jam_baru_tidak_boleh_di_bawah_jam_terlaksana(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();
        $layanan = app(ImportKompenService::class);
        $layanan->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1');

        // Cahaya Putri (21 jam) sudah melaksanakan 10 jam
        $baris = JumlahKompen::where('mahasiswa_id', Mahasiswa::where('nim', '6399990004')->value('id'))->first();
        $this->buatRealisasi($baris, 10);

        // File yang lebih baru menurunkan jamnya menjadi 5
        $baru = $hasil;
        foreach ($baru['blok'] as $i => $blok) {
            foreach ($blok['baris'] as $j => $mhs) {
                if ($mhs['nim'] === '6399990004') {
                    $baru['blok'][$i]['baris'][$j]['a'] = 5.0;
                }
            }
        }
        $baru['meta']['dicetak_pada'] = Carbon::create(2026, 5, 1, 10, 0, 0, 'Asia/Jakarta');

        $r = $layanan->simpan($baru, $periode, $admin, 'baru.pdf', 'hash-baru');

        $this->assertSame(1, $r['total']['ditolak']);
        $this->assertSame('6399990004', $r['galat'][0]['nim']);
        $this->assertSame(21, (int) $baris->fresh()->jumlah_jam);   // jam lama tidak berubah
    }

    public function test_hanya_baris_terpilih_yang_disimpan(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1', [], [], ['0:0']);

        $this->assertSame(1, $r['total']['disimpan']);
        $this->assertSame(9, $r['total']['dilewati_pengguna']);
        $this->assertSame(1, Mahasiswa::count());
        $this->assertSame(1, User::where('role', 'mahasiswa')->count());
        $this->assertSame(1, JumlahKompen::where('periode_id', $periode->id)->count());
    }

    public function test_semua_baris_dilewati_tidak_membuat_kelas(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1', [], [], []);

        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(10, $r['total']['dilewati_pengguna']);
        $this->assertSame(0, Kelas::count());
        $this->assertSame(['dilewati_pengguna', 'dilewati_pengguna'], array_column($r['blok'], 'status'));
    }

    public function test_baris_merah_tetap_ditolak_walau_dipilih(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();
        $hasil['blok'][0]['baris'][0]['total_sia'] = $hasil['blok'][0]['baris'][0]['a'] + 1;

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'uji.pdf', 'hash1', [], [], ['0:0', '0:1']);

        $this->assertSame(1, $r['total']['disimpan']);
        $this->assertSame(1, $r['total']['ditolak']);
        $this->assertSame(1, Mahasiswa::count());
    }

    public function test_baris_tanpa_checkbox_di_pratinjau_tetap_disimpan(): void
    {
        [$periode, $admin, , $hasil] = $this->siapkan();

        // Simulasikan baris 0:0 merah saat pratinjau (tidak punya checkbox),
        // lalu menjadi valid saat simpan karena data master diperbaiki.
        $semua = [];
        foreach ($hasil['blok'] as $i => $b) {
            foreach ($b['baris'] as $j => $r) {
                $semua[] = "{$i}:{$j}";
            }
        }
        $tersedia = array_values(array_diff($semua, ['0:0']));

        $r = app(ImportKompenService::class)->simpan(
            $hasil, $periode, $admin, 'uji.pdf', 'hash1', [], [], $tersedia, $tersedia
        );

        $this->assertSame(10, $r['total']['disimpan']);
        $this->assertSame(0, $r['total']['dilewati_pengguna']);
    }
}