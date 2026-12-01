<?php

namespace Tests\Feature;

use App\Models\Kompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Uji fondasi Sprint 3: CakupanRuang, RuangPolicy, dan KompenPolicy.
 * Belum ada rute; pemeriksaan lewat service dan policy langsung (T1.3, T1.4).
 */
class OtorisasiPengawasTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_cakupan_ruang_hanya_utama_dan_kedua(): void
    {
        $utama = $this->buatPengawas('Pengawas Utama', 'utama');
        $kedua = $this->buatPengawas('Pengawas Kedua', 'kedua');
        $lain  = $this->buatPengawas('Pengawas Lain', 'lain');

        $ruangA = $this->buatRuang($utama, $kedua, ['nama_ruang' => 'Lab A']);
        $ruangB = $this->buatRuang($lain, null, ['nama_ruang' => 'Lab B']);

        // Utama dan kedua sama-sama mendapat ruang A, tidak mendapat ruang B
        foreach ([$utama, $kedua] as $p) {
            $this->assertTrue($p->user->can('view', $ruangA));
            $this->assertFalse($p->user->can('view', $ruangB));
        }

        // Pengawas lain: ruang B, bukan ruang A
        $this->assertTrue($lain->user->can('view', $ruangB));
        $this->assertFalse($lain->user->can('view', $ruangA));
    }

    public function test_admin_melihat_semua_ruang_dan_role_lain_ditolak(): void
    {
        $utama = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($utama);

        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');
        $mhs   = $this->buatAkun('mahasiswa', '6304240001', 'Mhs');

        $this->assertTrue($admin->can('view', $ruang));
        $this->assertTrue($admin->can('update', $ruang));
        $this->assertFalse($admin->can('catatRealisasi', $ruang));
        $this->assertFalse($dosen->user->can('view', $ruang));
        $this->assertFalse($mhs->can('view', $ruang));
    }

    public function test_pengawas_utama_dan_kedua_setara_mengubah_ruang(): void
    {
        $utama = $this->buatPengawas('Pengawas Utama', 'utama');
        $kedua = $this->buatPengawas('Pengawas Kedua', 'kedua');
        $ruang = $this->buatRuang($utama, $kedua);

        foreach ([$utama, $kedua] as $p) {
            $this->assertTrue($p->user->can('update', $ruang));
            $this->assertTrue($p->user->can('ubahStatus', $ruang));
            $this->assertTrue($p->user->can('catatRealisasi', $ruang));
        }
    }

    public function test_kompen_policy_lihat_oleh_pemilik_dosen_dan_pengawas(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        Schema::disableForeignKeyConstraints();
        $kompen = Kompen::forceCreate([
            'jumlah_kompen_id'       => $mhs->jumlahKompen()->first()->id,
            'mahasiswa_id'           => $mhs->id,
            'ruang_id'               => $ruang->id,
            'status'                 => 'selesai',
            'tgl_kompen'             => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => 4,
            'divalidasi_pada'        => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        // Pengawas ruang itu boleh melihat dan mengelola
        $this->assertTrue($pengawas->user->can('view', $kompen));
        $this->assertTrue($pengawas->user->can('update', $kompen));
        $this->assertTrue($pengawas->user->can('delete', $kompen));

        // Dosen wali kelas mahasiswa boleh melihat, tidak boleh mengubah
        $this->assertTrue($dosen->user->can('view', $kompen));
        $this->assertFalse($dosen->user->can('update', $kompen));

        // Mahasiswa pemilik boleh melihat, tidak boleh mengubah
        $this->assertTrue($mhs->user->can('view', $kompen));
        $this->assertFalse($mhs->user->can('update', $kompen));

        // Admin hanya melihat realisasi, tidak boleh mengubah atau menghapus
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->assertTrue($admin->can('view', $kompen));
        $this->assertFalse($admin->can('update', $kompen));
        $this->assertFalse($admin->can('delete', $kompen));
    }

    public function test_pengawas_ruang_lain_tidak_boleh_mengelola_kompen(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);

        $pemilik = $this->buatPengawas('Pemilik', 'pemilik');
        $lain    = $this->buatPengawas('Lain', 'lain');
        $ruang   = $this->buatRuang($pemilik);

        Schema::disableForeignKeyConstraints();
        $kompen = Kompen::forceCreate([
            'jumlah_kompen_id'       => $mhs->jumlahKompen()->first()->id,
            'mahasiswa_id'           => $mhs->id,
            'ruang_id'               => $ruang->id,
            'status'                 => 'selesai',
            'tgl_kompen'             => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => 4,
            'divalidasi_pada'        => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        $this->assertFalse($lain->user->can('view', $kompen));
        $this->assertFalse($lain->user->can('update', $kompen));
        $this->assertFalse($lain->user->can('delete', $kompen));
    }

    /** T1.5: grup rute memakai role yang benar. */
    public function test_role_rute_pengawas_dan_mahasiswa(): void
    {
        // Middleware per rute: role yang tidak berhak ditolak sebelum controller dipanggil
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');
        $mhs   = $this->buatAkun('mahasiswa', '6304240001', 'Mhs');

        $this->actingAs($dosen->user)->get('/pengawasan')->assertForbidden();
        $this->actingAs($mhs)->get('/pengawasan')->assertForbidden();
        $this->actingAs($mhs)->get('/lokasi-saya')->assertForbidden();

        // Mahasiswa tidak boleh membuka dashboard pengawas
        $this->actingAs($mhs)->get('/dashboard/pengawas')->assertForbidden();
    }
}
