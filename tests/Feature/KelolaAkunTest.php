<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** NIP/NIK wajib diisi admin lewat Kelola Akun. */
class KelolaAkunTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_nip_wajib_saat_menambah_dosen(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin);

        $this->postJson(route('admin.akun.simpan', 'dosen'), [
            'nama'  => 'Dosen Baru',
            'email' => 'dosen.baru@uji.test',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');

        $this->assertDatabaseMissing('dosen_wali', ['nama_dosen' => 'Dosen Baru']);
    }

    public function test_nip_wajib_saat_menambah_pengawas(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin);

        $this->postJson(route('admin.akun.simpan', 'pengawas'), [
            'nama'  => 'Pengawas Baru',
            'email' => 'pengawas.baru@uji.test',
            'nip'   => '',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');

        $this->assertDatabaseMissing('pengawas', ['nama_pengawas' => 'Pengawas Baru']);
    }

    public function test_nip_wajib_saat_mengubah_akun(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Dosen Lama', 'dosen_lama');
        $dosen->update(['nip' => '12345678']);
        $this->actingAs($admin);

        $this->putJson(route('admin.akun.ubah', ['tipe' => 'dosen', 'id' => $dosen->id]), [
            'nama'  => 'Dosen Lama',
            'email' => 'dosen_lama@uji.test',
            'nip'   => '',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');

        $this->assertSame('12345678', $dosen->fresh()->nip);
    }

    public function test_nip_tidak_boleh_sama_dengan_username_akun_lain(): void
    {
        // Username (mis. NIM) diperiksa lebih dulu saat login, jadi NIP tidak boleh bentrok.
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->buatAkun('mahasiswa', '12345678');
        $this->actingAs($admin);

        $this->postJson(route('admin.akun.simpan', 'dosen'), [
            'nama'  => 'Dosen Baru',
            'email' => 'dosen.baru@uji.test',
            'nip'   => '12345678',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');
    }

    public function test_form_akun_menyebut_nip_nik_wajib(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->buatDosen('Dosen Tanpa Nip', 'dosen_tanpa_nip');

        $this->actingAs($admin)->get(route('admin.akun'))
            ->assertOk()
            ->assertSee('NIP/NIK')
            ->assertSee('Wajib diisi.')
            ->assertSee('NIP/NIK belum diisi');
    }

    public function test_admin_menambah_dosen_dengan_nip(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin);

        $this->postJson(route('admin.akun.simpan', 'dosen'), [
            'nama'  => 'Dosen Baru',
            'email' => 'dosen.baru@uji.test',
            'nip'   => '12345678',
        ])->assertCreated();

        $this->assertDatabaseHas('dosen_wali', [
            'nama_dosen' => 'Dosen Baru',
            'nip'        => '12345678',
        ]);
    }

    public function test_admin_mengubah_nip_dosen(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Dosen Lama', 'dosen_lama');
        $this->actingAs($admin);

        $this->putJson(route('admin.akun.ubah', ['tipe' => 'dosen', 'id' => $dosen->id]), [
            'nama'  => 'Dosen Lama',
            'email' => 'dosen_lama@uji.test',
            'nip'   => '87654321',
        ])->assertOk();

        $this->assertSame('87654321', $dosen->fresh()->nip);
    }

    public function test_nip_dosen_duplikat_ditolak(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosenA = $this->buatDosen('Dosen A', 'dosen_a');
        $dosenA->update(['nip' => '12345678']);
        $dosenB = $this->buatDosen('Dosen B', 'dosen_b');
        $this->actingAs($admin);

        $this->putJson(route('admin.akun.ubah', ['tipe' => 'dosen', 'id' => $dosenB->id]), [
            'nama'  => 'Dosen B',
            'email' => 'dosen_b@uji.test',
            'nip'   => '12345678',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');
    }

    public function test_nip_pengawas_duplikat_ditolak(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $pengawasA = $this->buatPengawas('Pengawas A', 'pengawas_a');
        $pengawasA->update(['nip' => '12345678']);
        $pengawasB = $this->buatPengawas('Pengawas B', 'pengawas_b');
        $this->actingAs($admin);

        // NIP adalah identitas orang: dua pengawas tidak boleh memakai NIP yang sama
        $this->putJson(route('admin.akun.ubah', ['tipe' => 'pengawas', 'id' => $pengawasB->id]), [
            'nama'  => 'Pengawas B',
            'email' => 'pengawas_b@uji.test',
            'nip'   => '12345678',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');

        $this->assertNull($pengawasB->fresh()->nip);
    }

    public function test_pengawas_boleh_punya_nip_berbeda(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $pengawas = $this->buatPengawas('Pengawas B', 'pengawas_b');
        $this->actingAs($admin);

        $this->putJson(route('admin.akun.ubah', ['tipe' => 'pengawas', 'id' => $pengawas->id]), [
            'nama'  => 'Pengawas B',
            'email' => 'pengawas_b@uji.test',
            'nip'   => '87654321',
        ])->assertOk();

        $this->assertSame('87654321', $pengawas->fresh()->nip);
    }

    public function test_nip_dosen_dan_pengawas_tidak_boleh_sama(): void
    {
        // NIP dipakai untuk login, jadi satu NIP hanya boleh menunjuk satu akun.
        $admin = $this->buatAkun('admin', 'admin_uji');
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '12345678']);
        $pengawas = $this->buatPengawas('Pengawas A', 'pengawas_a');
        $this->actingAs($admin);

        $this->putJson(route('admin.akun.ubah', ['tipe' => 'pengawas', 'id' => $pengawas->id]), [
            'nama'  => 'Pengawas A',
            'email' => 'pengawas_a@uji.test',
            'nip'   => '12345678',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');

        $this->assertNull($pengawas->fresh()->nip);
    }

    public function test_nip_bukan_angka_ditolak(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin);

        $this->postJson(route('admin.akun.simpan', 'dosen'), [
            'nama'  => 'Dosen Baru',
            'email' => 'dosen.baru@uji.test',
            'nip'   => 'abc',
        ])->assertStatus(422)->assertJsonValidationErrors('nip');
    }

    public function test_dosen_dengan_riwayat_impor_tidak_bisa_dihapus(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Dosen Pengimpor', 'dosen_impor');
        $kelas = $this->buatKelas($periode, null, 'A', 2024);

        \App\Models\RiwayatImpor::forceCreate([
            'user_id' => $dosen->user_id,
            'kelas_id' => $kelas->id,
            'periode_id' => $periode->id,
            'nama_berkas' => 'laporan.pdf',
            'hash_berkas' => str_repeat('a', 64),
        ]);

        $this->actingAs($admin)
            ->deleteJson(route('admin.akun.hapus', ['tipe' => 'dosen', 'id' => $dosen->id]))
            ->assertStatus(409);

        $this->assertDatabaseHas('dosen_wali', ['id' => $dosen->id]);
        $this->assertDatabaseHas('users', ['id' => $dosen->user_id]);
    }

    public function test_kelola_akun_tertutup_untuk_selain_admin(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'pengawas_uji');

        $this->actingAs($pengawas->user)
            ->get(route('admin.akun'))
            ->assertForbidden();

        $this->actingAs($pengawas->user)
            ->deleteJson(route('admin.akun.hapus', ['tipe' => 'pengawas', 'id' => $pengawas->id]))
            ->assertForbidden();

        $this->assertDatabaseHas('pengawas', ['id' => $pengawas->id]);
    }
}
