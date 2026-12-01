<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Periode;
use App\Models\Prodi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Periode import dibaca otomatis dari kode semester di footer PDF.
 * Pilihan manual tetap dipakai bila diisi; kode yang tidak cocok ditolak.
 */
class ImportPeriodeOtomatisTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private const BERKAS = 'tests/Fixtures/laporan-evaluasi.pdf';   // id_semester 20252 = 2025/2026 genap

    /** Unggahan file fixture yang isinya benar-benar dibaca parser. */
    private function berkas(): UploadedFile
    {
        if (! is_file(base_path(self::BERKAS))) {
            $this->markTestSkipped('Salin PDF contoh ke '.self::BERKAS);
        }

        return new UploadedFile(base_path(self::BERKAS), 'laporan.pdf', 'application/pdf', null, true);
    }

    private function siapkan(bool $periodeAktif = true): array
    {
        Prodi::forceCreate(['nama_prodi' => 'D4 Rekayasa Perangkat Lunak']);
        $periode = $this->buatPeriode('2025/2026', 'genap', $periodeAktif);
        $eva = $this->buatDosen('Eva Yumami', 'eva_uji');

        return [$periode, $eva];
    }

    public function test_periode_dibaca_otomatis_bila_tidak_dipilih(): void
    {
        [$periode, $eva] = $this->siapkan();

        // Ikuti redirect ke pratinjau: label periode hasil deteksi otomatis harus tampil
        $this->actingAs($eva->user)
            ->followingRedirects()
            ->post(route('kompen.import.pratinjau'), ['berkas' => $this->berkas()])
            ->assertSessionHasNoErrors()
            ->assertOk()
            ->assertSee('Genap 2025/2026');

        $this->assertSame('genap', $periode->semester);
    }

    public function test_pilihan_manual_tetap_dipakai(): void
    {
        [$periode, $eva] = $this->siapkan();

        $this->actingAs($eva->user)
            ->post(route('kompen.import.pratinjau'), ['periode_id' => $periode->id, 'berkas' => $this->berkas()])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_dosen_ditolak_bila_kode_semester_bukan_periode_aktif(): void
    {
        // File 2025/2026 genap, tetapi periode aktif lain
        [$periode, $eva] = $this->siapkan(false);
        $this->buatPeriode('2026/2027', 'ganjil', true);

        $this->actingAs($eva->user)
            ->post(route('kompen.import.pratinjau'), ['berkas' => $this->berkas()])
            ->assertSessionHasErrors('periode_id');

        $this->assertSame(0, Kelas::count());
    }

    public function test_kode_semester_tanpa_periode_meminta_pilih_manual(): void
    {
        // Hanya 2026/2027 ganjil ada, file untuk 2025/2026 genap
        $this->buatPeriode('2026/2027', 'ganjil', true);
        $eva = $this->buatDosen('Eva Yumami', 'eva_uji');

        $this->assertNull(Periode::dariKodeSiakad('20252'));

        $this->actingAs($eva->user)
            ->post(route('kompen.import.pratinjau'), ['berkas' => $this->berkas()])
            ->assertSessionHasErrors('periode_id');
    }
}
