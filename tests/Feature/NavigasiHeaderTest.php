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
            ->assertSee('Lokasi Kompensasi')
            // Menu umum sekarang juga tampil untuk mahasiswa (hanya melihat).
            ->assertSee('Data Kompensasi')
            ->assertSee('Informasi')
            ->assertSee('Galeri Kompensasi')
            ->assertSee('Tentang Sipkom')
            // Lokasi publik tidak diulang; mahasiswa memakai menu Lokasi Kompensasi.
            ->assertDontSee('href="'.route('publik.lokasi').'"', false)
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

    /** Pola "admin.ruang.*" juga cocok dengan Operasional Ruang; hanya satu anak yang boleh menyala. */
    public function test_hanya_satu_menu_ruang_yang_menyala(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $operasional = $this->actingAs($admin)->get(route('admin.ruang.operasional'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($operasional, 'nav-dropdown__item--aktif'));
        preg_match('/nav-dropdown__item nav-dropdown__item--aktif">\s*([^<]+)\s*</', $operasional, $cocok);
        $this->assertSame('Operasional Ruang', trim($cocok[1] ?? ''));

        $kelola = $this->actingAs($admin)->get(route('admin.ruang.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($kelola, 'nav-dropdown__item--aktif'));
        preg_match('/nav-dropdown__item nav-dropdown__item--aktif">\s*([^<]+)\s*</', $kelola, $cocok);
        $this->assertSame('Ruang Kompensasi', trim($cocok[1] ?? ''));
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

    /** Menu umum yang diminta klien: pengawas melihat Data Kompensasi publik + Informasi. */
    public function test_pengawas_melihat_menu_umum_tanpa_menu_kelola_dosen(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        $this->actingAs($pengawas->user)->get(route('pengawas.lokasi'))
            ->assertOk()
            ->assertSee('Data Kompensasi')
            ->assertSee(route('publik.data'))
            ->assertSee('Informasi')
            ->assertSee('Lokasi Kompensasi')
            ->assertSee('Galeri Kompensasi')
            ->assertSee('Tentang Sipkom')
            // Halaman kelola dosen/admin tidak boleh muncul di menu pengawas.
            ->assertDontSee('href="'.route('kompen.index').'"', false);
    }

    /** Dosen wali mendapat menu umum, tetapi tetap memakai Data Kompensasi versi kelola. */
    public function test_dosen_wali_melihat_menu_umum_tanpa_menu_admin(): void
    {
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');

        $this->actingAs($dosen->user)->get(route('kompen.index'))
            ->assertOk()
            ->assertSee(route('kompen.index'))
            ->assertSee('Informasi')
            ->assertSee('Lokasi Kompensasi')
            ->assertSee('Galeri Kompensasi')
            ->assertSee('Tentang Sipkom')
            ->assertDontSee('href="'.route('admin.ruang.operasional').'"', false);
    }

    /** Induk "Informasi" menyala saat halaman Lokasi publik dibuka. */
    public function test_grup_informasi_menyala_di_halaman_lokasi_publik(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        $this->actingAs($pengawas->user)->get(route('publik.lokasi'))
            ->assertOk()
            ->assertSee('nav__link--dropdown nav__link--aktif', false)
            ->assertSee('nav-dropdown__item--aktif', false)
            ->assertSee('Halaman ini hanya untuk melihat', false)
            ->assertDontSee('Login untuk mengajukan');
    }

    /** Semua halaman umum tetap terbuka untuk pengawas dan dosen. */
    public function test_pengawas_dan_dosen_bisa_membuka_semua_halaman_umum(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');

        foreach ([$pengawas->user, $dosen->user] as $user) {
            foreach (['publik.data', 'publik.lokasi', 'publik.galeri', 'tentang'] as $rute) {
                $this->actingAs($user)->get(route($rute))->assertOk();
            }
        }
    }

    /** Hak tulis tetap ditolak walau halaman umum sekarang tampil di menu. */
    public function test_hak_tulis_tetap_ditolak_untuk_peran_yang_tidak_berwenang(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');

        // Pengawas tidak boleh masuk area kelola dosen/admin.
        $this->actingAs($pengawas->user)->get(route('kompen.index'))->assertForbidden();
        $this->actingAs($pengawas->user)->postJson(route('kompen.kewajiban.simpan'), [])->assertForbidden();
        $this->actingAs($pengawas->user)->get(route('admin.dashboard'))->assertForbidden();

        // Dosen tidak boleh masuk area operasional pengawas.
        $this->actingAs($dosen->user)->postJson(route('pengawas.realisasi.catat'), [])->assertForbidden();
        $this->actingAs($dosen->user)->get(route('pengawas.pengawasan'))->assertForbidden();
    }

    /** Urutan menu mengikuti permintaan klien: menu umum dekat Beranda/Dashboard. */
    public function test_urutan_menu_sesuai_permintaan_klien(): void
    {
        // Dosen: Beranda, Data Kompensasi, Pemantauan, Informasi.
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');
        $this->actingAs($dosen->user)->get(route('kompen.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'href="'.route('beranda').'"',
                'href="'.route('kompen.index').'"',
                'href="'.route('kompen.pemantauan').'"',
                'Informasi',
            ], false);

        // Pengawas: Beranda, Dashboard, Data Kompensasi, Ruang Saya, Pengawasan, Informasi.
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->actingAs($pengawas->user)->get(route('pengawas.lokasi'))
            ->assertOk()
            ->assertSeeInOrder([
                'href="'.route('beranda').'"',
                'href="'.route('pengawas.dashboard').'"',
                'href="'.route('publik.data').'"',
                'href="'.route('pengawas.lokasi').'"',
                'Pengawasan',
                'Informasi',
            ], false);

        // Mahasiswa: Beranda, Kompensasi Saya, Data Kompensasi, Lokasi,
        // lalu Informasi paling kanan (pola yang sama dengan peran lain).
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $this->actingAs($mhs->user)->get(route('kompen-saya'))
            ->assertOk()
            ->assertSeeInOrder([
                'href="'.route('beranda').'"',
                'href="'.route('kompen-saya').'"',
                'href="'.route('publik.data').'"',
                'href="'.route('mahasiswa.lokasi').'"',
                'Informasi',
            ], false);
    }
}
