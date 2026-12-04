<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Aktivasi periode dan perlindungan identitas periode yang sudah berdata. */
class PeriodeAdminTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_identitas_periode_berdata_tidak_bisa_diubah(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $periode = $this->buatPeriode('2025/2026', 'genap', true);
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);

        $this->actingAs($admin)->putJson(route('admin.periode.update', $periode->id), [
            'tahun_ajaran' => '2026/2027',
            'semester'     => 'ganjil',
            'aktif'        => false,
        ])->assertStatus(409);

        $this->assertSame('2025/2026', $periode->fresh()->tahun_ajaran);
        $this->assertSame('genap', $periode->fresh()->semester);
    }

    public function test_aktivasi_menonaktifkan_periode_lama_dan_menyalin_penugasan(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $lama = $this->buatPeriode('2025/2026', 'genap', true);
        $baru = $this->buatPeriode('2026/2027', 'ganjil', false);
        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');
        $kelas = $this->buatKelas($lama, $dosen);

        $this->actingAs($admin)
            ->patchJson(route('admin.periode.aktifkan', $baru->id))
            ->assertOk();

        $this->assertFalse($lama->fresh()->aktif);
        $this->assertTrue($baru->fresh()->aktif);
        $this->assertDatabaseHas('penugasan_dosen_wali', [
            'kelas_id' => $kelas->id,
            'periode_id' => $baru->id,
            'dosen_wali_id' => $dosen->id,
        ]);
    }
}
