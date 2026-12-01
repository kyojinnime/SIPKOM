<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\PenugasanDosenWali;
use App\Models\PenugasanTertunda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Nonaktifkan akun dosen wali: kelasnya dilepas agar muncul sebagai "belum ada dosen wali".
 * Aktifkan kembali: hanya kelas yang masih kosong yang dipulihkan.
 */
class PenonaktifanDosenTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_nonaktif_melepas_penugasan_dan_kelas_tampil_di_dashboard(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen, 'C');
        $this->actingAs($admin);

        $this->patchJson(route('admin.akun.toggle', ['tipe' => 'dosen', 'id' => $dosen->id]))
            ->assertOk();

        $this->assertFalse($dosen->user->fresh()->is_active);
        $this->assertDatabaseMissing('penugasan_dosen_wali', [
            'kelas_id' => $kelas->id, 'periode_id' => $periode->id,
        ]);
        // Penugasan disimpan untuk dipulihkan nanti
        $this->assertDatabaseHas('penugasan_tertunda', [
            'kelas_id' => $kelas->id, 'dosen_wali_id' => $dosen->id,
        ]);

        // Dashboard admin harus menyebut kelas ini sebagai tanpa dosen wali
        $res = $this->get(route('admin.dashboard'));
        $res->assertOk()->assertViewHas('jumlahKelasTanpa', 1);
        $res->assertViewHas('kelasTanpa', fn ($rows) => $rows->contains('id', $kelas->id));
    }

    public function test_aktif_kembali_memulihkan_kelas_yang_masih_kosong(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen, 'C');
        $this->actingAs($admin);

        $this->patchJson(route('admin.akun.toggle', ['tipe' => 'dosen', 'id' => $dosen->id]));
        $this->patchJson(route('admin.akun.toggle', ['tipe' => 'dosen', 'id' => $dosen->id]))
            ->assertOk();

        $this->assertTrue($dosen->user->fresh()->is_active);
        $this->assertDatabaseHas('penugasan_dosen_wali', [
            'kelas_id' => $kelas->id, 'periode_id' => $periode->id, 'dosen_wali_id' => $dosen->id,
        ]);
        $this->assertDatabaseMissing('penugasan_tertunda', ['kelas_id' => $kelas->id]);
    }

    public function test_aktif_kembali_tidak_mengambil_kelas_yang_sudah_ada_wali_baru(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $lama = $this->buatDosen('Eva Lama', 'eva_lama');
        $baru = $this->buatDosen('Eva Baru', 'eva_baru');
        $kelas = $this->buatKelas($periode, $lama, 'C');
        $this->actingAs($admin);

        // Nonaktifkan Eva Lama, lalu kelas diberikan kepada dosen lain
        $this->patchJson(route('admin.akun.toggle', ['tipe' => 'dosen', 'id' => $lama->id]));
        PenugasanDosenWali::create([
            'kelas_id' => $kelas->id, 'periode_id' => $periode->id, 'dosen_wali_id' => $baru->id,
        ]);

        // Aktifkan lagi: kelas tetap milik dosen baru
        $this->patchJson(route('admin.akun.toggle', ['tipe' => 'dosen', 'id' => $lama->id]))
            ->assertOk();

        $this->assertSame(
            $baru->id,
            (int) PenugasanDosenWali::where('kelas_id', $kelas->id)->value('dosen_wali_id')
        );
        $this->assertSame(0, PenugasanTertunda::where('kelas_id', $kelas->id)->count());
    }

    public function test_nonaktif_tanpa_penugasan_tetap_aman(): void
    {
        $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Tanpa Kelas', 'tanpa_kelas');
        $this->actingAs($admin);

        $this->patchJson(route('admin.akun.toggle', ['tipe' => 'dosen', 'id' => $dosen->id]))
            ->assertOk()
            ->assertJsonPath('pesan', 'Akun dinonaktifkan.');
    }

    public function test_kelas_menandai_dosen_wali_yang_akunnya_nonaktif(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen, 'C');

        // Data lama: akun dinonaktifkan langsung tanpa melewati tombol (penugasan masih ada)
        $dosen->user->update(['is_active' => false]);

        $this->actingAs($admin)->get(route('admin.kelas.index'))
            ->assertOk()
            ->assertSee('Akun nonaktif, ganti segera');
    }
}
