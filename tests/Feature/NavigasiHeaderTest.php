<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Navigasi header per peran: menu yang tidak berhak tidak dirender sama sekali. */
class NavigasiHeaderTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_tamu_hanya_melihat_menu_publik(): void
    {
        $this->get(route('beranda'))
            ->assertOk()
            ->assertSee('Beranda')
            ->assertSee('Tentang Sipkom')
            ->assertSee('Data Kompensasi')
            ->assertSee('Lokasi Kompensasi')
            ->assertSee('Galeri Kompensasi')
            ->assertDontSee('Kompensasi Saya')
            ->assertDontSee('Ruang Saya')
            ->assertDontSee('Program Studi');
    }

    public function test_mahasiswa_tidak_melihat_menu_pengawas(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);

        $this->actingAs($mhs->user)->get(route('kompen-saya'))
            ->assertOk()
            ->assertSee('Kompensasi Saya')
            ->assertSee('Ajukan Kompensasi')
            ->assertSee(route('mahasiswa.laporan'))
            ->assertDontSee('Ruang Saya')
            ->assertDontSee('Data Diawasi')
            ->assertDontSee('Pengajuan Masuk');
    }

    public function test_pengawas_melihat_ruang_saya_dan_pengajuan_masuk(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas);

        $this->actingAs($pengawas->user)->get(route('pengawas.lokasi'))
            ->assertOk()
            ->assertSee('Ruang Saya')
            ->assertSee('Data Diawasi')
            ->assertSee('Pengajuan Masuk')
            ->assertDontSee('Program Studi');
    }

    public function test_pengawas_tidak_melihat_menu_admin(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        $this->actingAs($pengawas->user)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertDontSee('Kelola Akun')
            ->assertDontSee('Ruang Kompensasi');
    }

    public function test_admin_melihat_menu_kompen_dan_akun(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)->get(route('kompen.index'))
            ->assertOk()
            ->assertSee('Data Kompensasi')
            ->assertSee('Kelola Akun')
            ->assertSee('Program Studi')
            ->assertSee('Ruang Kompensasi')
            ->assertDontSee('Ruang Saya');
    }

    public function test_dosen_wali_hanya_beranda_pemantauan_dan_data_kompen(): void
    {
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');

        $this->actingAs($dosen->user)->get(route('kompen.index'))
            ->assertOk()
            ->assertSee('Pemantauan')
            ->assertSee('Data Kompensasi')
            ->assertDontSee('Ruang Saya')
            ->assertDontSee('Kompensasi Saya')
            ->assertDontSee('Kelola Akun');
    }

    public function test_induk_dropdown_menyala_saat_halaman_anak_dibuka(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        // Halaman Pengajuan ada di dalam induk "Pengawasan"
        $this->actingAs($pengawas->user)->get(route('pengawas.pengajuan'))
            ->assertOk()
            ->assertSee('nav__link--dropdown nav__link--aktif', false)
            ->assertSee('nav-dropdown__item--aktif', false);
    }

    public function test_admin_dashboard_menaut_ke_kelola_ruang_bukan_lokasi_saya(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->buatPeriode();

        $this->actingAs($admin)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.ruang.index'))
            ->assertDontSee(route('pengawas.lokasi'));
    }
}
