<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Dashboard admin: ringkasan periode aktif dan tindak lanjut. */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_ringkasan_dan_tindak_lanjut_tampil(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $eva = $this->buatDosen('Eva Yumami', 'eva');

        $denganWali = $this->buatKelas($periode, $eva, 'C', 2024);
        $tanpaWali = $this->buatKelas($periode, null, 'A', 2023);
        // Kelas angkatan lama sudah lulus, jadi tidak boleh masuk antrean dosen wali.
        $lulus = $this->buatKelas($periode, null, 'A', 2021);

        $this->buatMahasiswa($denganWali, '6304240001', 'Belum Selesai', $periode, 16);
        $selesai = $this->buatMahasiswa($denganWali, '6304240002', 'Sudah Selesai', $periode, 5);
        $this->buatRealisasi(JumlahKompen::where('mahasiswa_id', $selesai->id)->firstOrFail(), 5);
        $besar = $this->buatMahasiswa($tanpaWali, '6304230003', 'Jam Besar', $periode, 80);

        // Kewajiban bernilai 0 tidak dihitung sebagai mahasiswa berkompensasi.
        $nol = $this->buatMahasiswa($denganWali, '6304240004', 'Tanpa Kewajiban');
        JumlahKompen::forceCreate([
            'mahasiswa_id' => $nol->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 0,
        ]);

        $res = $this->actingAs($admin)->get(route('admin.dashboard'));

        $res->assertOk()
            ->assertSee('Dashboard Admin')
            ->assertSee('Jam Besar')
            ->assertSee('Kelas tanpa dosen wali')
            ->assertSee('6A');

        $res->assertViewHas('hitung', fn ($h) => $h['total'] === 3
            && $h['selesai'] === 1
            && $h['belum'] === 2
            && $h['sisa'] === 96);

        $res->assertViewHas('mahasiswaBesar', fn ($rows) => $rows->count() === 1
            && $rows->first()->mahasiswa_id === $besar->id);

        $res->assertViewHas('kelasTanpa', fn ($rows) => $rows->count() === 1
            && $rows->first()->id === $tanpaWali->id
            && ! $rows->contains('id', $lulus->id));
    }

    public function test_menu_dashboard_admin_menunjuk_halaman_admin(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->buatPeriode();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.dashboard'))
            ->assertSee('nav__link--aktif', false);
    }

    public function test_role_lain_ditolak(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'pengawas_uji');

        $this->actingAs($pengawas->user)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_tanpa_periode_aktif_menampilkan_ajakan_kelola_periode(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->buatPeriode('2025/2026', 'genap', false);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('periode', null)
            ->assertSee('Belum ada periode aktif')
            ->assertSee('Kelola Periode');
    }
}
