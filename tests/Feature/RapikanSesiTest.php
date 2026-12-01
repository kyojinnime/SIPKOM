<?php

namespace Tests\Feature;

use App\Models\SesiRuang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Perbaikan data lama: ruang "dibuka" tanpa sesi dibuatkan sesi, ruang berkuota kosong ditutup. */
class RapikanSesiTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_ruang_terbuka_tanpa_sesi_dibuatkan_sesi(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, [
            'status_tersedia' => true, 'kuota' => 4, 'nama_ruang' => 'Lab Yatim',
        ]);

        $this->assertSame(0, SesiRuang::count());

        $this->artisan('sipkom:rapikan-sesi')->assertSuccessful();

        $sesi = SesiRuang::where('ruang_id', $ruang->id)->first();
        $this->assertNotNull($sesi);
        $this->assertNull($sesi->ditutup_pada);
        $this->assertSame(4, $sesi->kuota);
    }

    public function test_ruang_terbuka_dengan_kuota_kosong_ditutup(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, [
            'status_tersedia' => true, 'kuota' => null,
        ]);

        $this->artisan('sipkom:rapikan-sesi')->assertSuccessful();

        $this->assertFalse($ruang->fresh()->status_tersedia);
        $this->assertSame(0, SesiRuang::count());
    }

    public function test_ruang_yang_sudah_punya_sesi_tidak_digandakan(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['status_tersedia' => true, 'kuota' => 3]);

        $this->buatSesi($ruang, $pengawas->user);

        $this->artisan('sipkom:rapikan-sesi')->assertSuccessful();
        $this->artisan('sipkom:rapikan-sesi')->assertSuccessful();

        $this->assertSame(1, SesiRuang::where('ruang_id', $ruang->id)->count());
    }

    public function test_dry_run_tidak_mengubah_data(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['status_tersedia' => true, 'kuota' => 2]);
        $kosong = $this->buatRuang($pengawas, null, [
            'status_tersedia' => true, 'kuota' => null, 'nama_ruang' => 'Lab Tanpa Kuota',
        ]);

        $this->artisan('sipkom:rapikan-sesi', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, SesiRuang::count());
        $this->assertTrue($ruang->fresh()->status_tersedia);
        $this->assertTrue($kosong->fresh()->status_tersedia);
    }

    public function test_ruang_tutup_tidak_disentuk_sesi(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas, null, ['status_tersedia' => false, 'kuota' => 5]);

        $this->artisan('sipkom:rapikan-sesi')->assertSuccessful();

        $this->assertSame(0, SesiRuang::count());
    }

    public function test_setelah_perbaikan_mahasiswa_melihat_ruang(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas, null, [
            'status_tersedia' => true, 'kuota' => 3, 'nama_ruang' => 'Lab Jaringan',
        ]);

        $this->artisan('sipkom:rapikan-sesi')->assertSuccessful();

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Lab Jaringan')
            ->assertSee('Tersedia');
    }
}
