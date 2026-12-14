<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\PengajuanKompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Pemantauan mahasiswa perwalian untuk dosen wali (dan admin). */
class PemantauanTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_dosen_wali_melihat_mahasiswa_perwaliannya(): void
    {
        $periode = $this->buatPeriode();
        $dosenA = $this->buatDosen('Dosen A', 'dosen_a');
        $dosenB = $this->buatDosen('Dosen B', 'dosen_b');

        $kelasA = $this->buatKelas($periode, $dosenA, 'A');
        $kelasB = $this->buatKelas($periode, $dosenB, 'B');

        $this->buatMahasiswa($kelasA, '6304240001', 'Mahasiswa Perwalian', $periode, 16, true);
        $this->buatMahasiswa($kelasB, '6304240002', 'Mahasiswa Lain', $periode, 16, true);

        $this->actingAs($dosenA->user)->get(route('kompen.pemantauan'))
            ->assertOk()
            ->assertSee('Pemantauan Mahasiswa')
            ->assertSee('Mahasiswa Perwalian')
            ->assertDontSee('Mahasiswa Lain');
    }

    public function test_ringkasan_menghitung_status(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen', 'dosen_a');
        $kelas = $this->buatKelas($periode, $dosen);

        $belum = $this->buatMahasiswa($kelas, '6304240001', 'Belum Mulai', $periode, 8, true);
        $selesai = $this->buatMahasiswa($kelas, '6304240002', 'Sudah Selesai', $periode, 4);

        $baris = JumlahKompen::where('mahasiswa_id', $selesai->id)->firstOrFail();
        $this->buatRealisasi($baris, 4);

        $this->actingAs($dosen->user)->get(route('kompen.pemantauan'))
            ->assertOk()
            ->assertViewHas('hitung', fn ($h) => $h['total'] === 2
                && $h['selesai'] === 1
                && $h['belum'] === 1
                && $h['sisa'] === 8);
    }

    public function test_pengajuan_aktif_mahasiswa_perwalian_tampil(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen', 'dosen_a');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Ajukan', $periode, 8, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Pemantauan']);
        $this->buatPengajuan($mhs, $ruang, null, PengajuanKompen::MENUNGGU);

        $this->actingAs($dosen->user)->get(route('kompen.pemantauan'))
            ->assertOk()
            ->assertSee('Pengajuan aktif mahasiswa perwalian')
            ->assertSee('Lab Pemantauan')
            ->assertViewHas('hitung', fn ($h) => $h['menunggu'] === 1);
    }

    public function test_filter_status_menyaring_daftar(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen', 'dosen_a');
        $kelas = $this->buatKelas($periode, $dosen);

        $this->buatMahasiswa($kelas, '6304240001', 'Belum Mulai', $periode, 8, true);
        $selesai = $this->buatMahasiswa($kelas, '6304240002', 'Sudah Selesai', $periode, 4, true);

        $baris = JumlahKompen::where('mahasiswa_id', $selesai->id)->firstOrFail();
        $this->buatRealisasi($baris, 4);

        $this->actingAs($dosen->user)->get(route('kompen.pemantauan', ['status' => 'selesai']))
            ->assertOk()
            ->assertSee('Sudah Selesai')
            ->assertViewHas('totalTampil', 1);

        // "Belum Mulai" tetap ada sebagai teks opsi filter, jadi dicek lewat jumlah baris
        $this->actingAs($dosen->user)->get(route('kompen.pemantauan', ['status' => 'belum_mulai']))
            ->assertOk()
            ->assertSee('Belum Mulai')
            ->assertDontSee('Sudah Selesai')
            ->assertViewHas('totalTampil', 1);
    }

    public function test_role_lain_ditolak(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->actingAs($pengawas->user)->get(route('kompen.pemantauan'))->assertForbidden();

        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa', $periode, 8, true);
        $this->actingAs($mhs->user)->get(route('kompen.pemantauan'))->assertForbidden();
    }

    public function test_admin_melihat_semua_mahasiswa(): void
    {
        $periode = $this->buatPeriode();
        $dosenA = $this->buatDosen('Dosen A', 'dosen_a');
        $dosenB = $this->buatDosen('Dosen B', 'dosen_b');

        $this->buatMahasiswa($this->buatKelas($periode, $dosenA, 'A'), '6304240001', 'Mahasiswa A', $periode, 8);
        $this->buatMahasiswa($this->buatKelas($periode, $dosenB, 'B'), '6304240002', 'Mahasiswa B', $periode, 8);

        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)->get(route('kompen.pemantauan'))
            ->assertOk()
            ->assertSee('Mahasiswa A')
            ->assertSee('Mahasiswa B');
    }

    public function test_menu_data_kompen_tidak_menyala_di_halaman_pemantauan(): void
    {
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');

        $html = $this->actingAs($dosen->user)->get(route('kompen.pemantauan'))->assertOk()->getContent();

        // Hanya satu tautan yang berkelas aktif, yaitu Pemantauan
        $this->assertSame(1, substr_count($html, 'nav__link nav__link--aktif'));
        $this->assertStringContainsString('nav__link nav__link--aktif', $html);
    }

    public function test_menu_data_kompen_tidak_menyala_di_pemantauan_untuk_admin(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $html = $this->actingAs($admin)->get(route('kompen.pemantauan'))->assertOk()->getContent();

        // Admin tidak punya tautan biasa yang aktif; hanya induk dropdown Monitoring
        $this->assertSame(0, substr_count($html, 'nav__link nav__link--aktif'));
        $this->assertStringContainsString('nav__link--dropdown nav__link--aktif', $html);
    }

    public function test_pencarian_berbentuk_array_tidak_menyebabkan_galat(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen', 'dosen_a');
        $kelas = $this->buatKelas($periode, $dosen);
        $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 8, true);

        $this->actingAs($dosen->user)
            ->get(route('kompen.pemantauan', ['q' => ['bukan-teks']]))
            ->assertOk()
            ->assertViewHas('q', '');
    }

    public function test_halaman_di_luar_jangkauan_dikembalikan_ke_halaman_terakhir(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen', 'dosen_a');
        $kelas = $this->buatKelas($periode, $dosen);
        $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 8, true);

        $this->actingAs($dosen->user)
            ->get(route('kompen.pemantauan', ['page' => 999]))
            ->assertOk()
            ->assertViewHas('daftar', fn ($daftar) => $daftar->currentPage() === 1);
    }

    public function test_dosen_tanpa_data_dosen_wali_mendapat_pesan_jelas(): void
    {
        $periode = $this->buatPeriode();
        $this->buatKelas($periode, null);
        $akun = $this->buatAkun('dosen_wali', 'dosen_tanpa_profil');

        $this->actingAs($akun)->get(route('kompen.pemantauan'))
            ->assertOk()
            ->assertSee('Data dosen wali untuk akun Anda belum terdaftar');
    }

    public function test_tanpa_periode_mendapat_pesan_jelas(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)->get(route('kompen.pemantauan'))
            ->assertOk()
            ->assertSee('Belum ada periode');
    }

    public function test_pencarian_nol_tetap_terbawa_di_tautan_filter(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240000', 'Mahasiswa Nol', $periode, 8, true);

        $this->actingAs($admin)
            ->get(route('kompen.pemantauan', ['periode' => $periode->id, 'q' => '0']))
            ->assertOk()
            ->assertSee('q=0', false);
    }

    public function test_pemantauan_menawarkan_ukuran_halaman_yang_sama(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen', 'dosen_a');
        $kelas = $this->buatKelas($periode, $dosen);
        $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 8, true);

        $this->actingAs($dosen->user)
            ->get(route('kompen.pemantauan', ['per_page' => 50]))
            ->assertOk()
            ->assertSee('Baris per halaman')
            ->assertSee('name="per_page" value="50"', false)
            ->assertViewHas('perHalaman', 50);
    }
}
