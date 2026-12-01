<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\PenugasanDosenWali;
use App\Models\Prodi;
use App\Models\RiwayatImpor;
use App\Services\Impor\ImportKompenService;
use App\Services\Impor\PdfSiakadParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Dosen wali hanya boleh mengimpor kelas dengan DPA namanya sendiri dan bukan milik dosen lain.
 * Kelas milik dosen lain ditolak, sehingga simpan tidak mengubah data apa pun.
 */
class ImportKepemilikanTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private const BERKAS = 'tests/Fixtures/laporan-evaluasi.pdf';

    private function siapkan(): array
    {
        if (! is_file(base_path(self::BERKAS))) {
            $this->markTestSkipped('Salin PDF contoh ke '.self::BERKAS);
        }

        $periode = $this->buatPeriode('2025/2026', 'genap', true);
        Prodi::forceCreate(['nama_prodi' => 'D4 Rekayasa Perangkat Lunak']);
        $eva = $this->buatDosen('Eva Yumami', 'eva_uji');
        $budi = $this->buatDosen('Budi Santoso', 'budi_uji');
        $hasil = app(PdfSiakadParser::class)->parse(base_path(self::BERKAS));

        return [$periode, $eva, $budi, $hasil];
    }

    public function test_dosen_lain_tidak_bisa_mengimpor_kelas_dosen_pemilik(): void
    {
        [$periode, , $budi, $hasil] = $this->siapkan();

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $budi->user, 'eva.pdf', 'hash1');

        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(['ditolak', 'ditolak'], array_column($r['blok'], 'status'));
        $this->assertSame(0, Kelas::count());
        $this->assertSame(0, Mahasiswa::count());
        $this->assertSame(0, JumlahKompen::count());
        $this->assertSame(0, PenugasanDosenWali::count());
        $this->assertSame(0, RiwayatImpor::count());
        $this->assertStringContainsString('bukan nama Anda', $r['galat'][0]['alasan']);
    }

    public function test_dosen_tidak_bisa_mengambil_kelas_yang_ditugaskan_ke_dosen_lain(): void
    {
        [$periode, $eva, $budi, $hasil] = $this->siapkan();
        app(ImportKompenService::class)->simpan($hasil, $periode, $eva->user, 'eva.pdf', 'hash1');
        $jamAwal = (int) JumlahKompen::sum('jumlah_jam');
        $riwayatAwal = RiwayatImpor::count();

        // Budi mengunggah file yang sama: DPA di file adalah Eva
        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $budi->user, 'eva.pdf', 'hash1');

        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(['ditolak', 'ditolak'], array_column($r['blok'], 'status'));
        $this->assertSame($riwayatAwal, RiwayatImpor::count());
        $this->assertSame($jamAwal, (int) JumlahKompen::sum('jumlah_jam'));
        $this->assertSame(2, PenugasanDosenWali::where('dosen_wali_id', $eva->id)->count());
        $this->assertSame(0, PenugasanDosenWali::where('dosen_wali_id', $budi->id)->count());
    }

    public function test_dosen_pemilik_dpa_tetap_bisa_mengimpor_kelasnya(): void
    {
        [$periode, $eva, , $hasil] = $this->siapkan();

        $r = app(ImportKompenService::class)->simpan($hasil, $periode, $eva->user, 'eva.pdf', 'hash1');

        $this->assertSame(10, $r['total']['disimpan']);
        $this->assertSame([], $r['galat']);
        $this->assertSame(2, Kelas::count());
        $this->assertSame(2, PenugasanDosenWali::where('dosen_wali_id', $eva->id)->count());
    }
}
