<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\RiwayatImpor;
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

    private const BERKAS = 'tests/Fixtures/sintetis-1.pdf';   // id_semester 20252 = 2025/2026 genap

    /** Unggahan file fixture yang isinya benar-benar dibaca parser. */
    private function berkas(): UploadedFile
    {
        $this->assertFileExists(base_path(self::BERKAS), 'Jalankan php tests/Fixtures/buat-fixture.php');

        return new UploadedFile(base_path(self::BERKAS), 'laporan.pdf', 'application/pdf', null, true);
    }

    private function siapkan(bool $periodeAktif = true): array
    {
        Prodi::forceCreate(['nama_prodi' => 'D4 Rekayasa Perangkat Lunak']);
        $periode = $this->buatPeriode('2025/2026', 'genap', $periodeAktif);
        $rina = $this->buatDosen('Rina Kartika', 'rina_uji');

        return [$periode, $rina];
    }

    public function test_periode_dibaca_otomatis_bila_tidak_dipilih(): void
    {
        [$periode, $rina] = $this->siapkan();

        // Ikuti redirect ke pratinjau: label periode hasil deteksi otomatis harus tampil
        $this->actingAs($rina->user)
            ->followingRedirects()
            ->post(route('kompen.import.pratinjau'), ['berkas' => $this->berkas()])
            ->assertSessionHasNoErrors()
            ->assertOk()
            ->assertSee('Genap 2025/2026');

        $this->assertSame('genap', $periode->semester);
    }

    public function test_pilihan_manual_tetap_dipakai(): void
    {
        [$periode, $rina] = $this->siapkan();

        $this->actingAs($rina->user)
            ->post(route('kompen.import.pratinjau'), ['periode_id' => $periode->id, 'berkas' => $this->berkas()])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_dosen_ditolak_bila_kode_semester_bukan_periode_aktif(): void
    {
        // File 2025/2026 genap, tetapi periode aktif lain
        [$periode, $rina] = $this->siapkan(false);
        $this->buatPeriode('2026/2027', 'ganjil', true);

        $this->actingAs($rina->user)
            ->post(route('kompen.import.pratinjau'), ['berkas' => $this->berkas()])
            ->assertSessionHasErrors('periode_id');

        $this->assertSame(0, Kelas::count());
    }

    public function test_kode_semester_tanpa_periode_meminta_pilih_manual(): void
    {
        // Hanya 2026/2027 ganjil ada, file untuk 2025/2026 genap
        $this->buatPeriode('2026/2027', 'ganjil', true);
        $rina = $this->buatDosen('Rina Kartika', 'rina_uji');

        $this->assertNull(Periode::dariKodeSiakad('20252'));

        $this->actingAs($rina->user)
            ->post(route('kompen.import.pratinjau'), ['berkas' => $this->berkas()])
            ->assertSessionHasErrors('periode_id');
    }

    public function test_rekap_ditolak_bila_file_identik_sudah_diimpor_untuk_periode_aktif(): void
    {
        // File yang sama sudah diterapkan ke periode aktif; tidak boleh diarsipkan
        // sebagai rekap periode lama.
        [$aktif] = $this->siapkan();
        $lama = $this->buatPeriode('2024/2025', 'ganjil', false);
        $admin = $this->buatAkun('admin', 'admin_rekap_http');
        $kelas = $this->buatKelas($aktif, null, 'C', 2024);

        RiwayatImpor::forceCreate([
            'user_id'      => $admin->id,
            'kelas_id'     => $kelas->id,
            'periode_id'   => $aktif->id,
            'nama_berkas'  => 'aktif.pdf',
            'hash_berkas'  => hash_file('sha256', base_path(self::BERKAS)),
            'dicetak_pada' => now(),
            'mode'         => 'aktif',
            'status'       => 'diterapkan',
            'ringkasan'    => ['disimpan' => 1],
        ]);

        $this->actingAs($admin)
            ->post(route('kompen.import.pratinjau'), [
                'mode'       => 'rekap',
                'periode_id' => $lama->id,
                'berkas'     => $this->berkas(),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('berkas');

        $this->assertSame(1, RiwayatImpor::count());
    }
}
