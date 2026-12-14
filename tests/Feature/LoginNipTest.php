<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Login dosen wali dan pengawas memakai NIP yang terdaftar. */
class LoginNipTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('ip|127.0.0.1');
    }

    public function test_dosen_bisa_login_dengan_nip(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '198701234567890123']);

        $this->post(route('login.proses'), [
            'username' => '198701234567890123',
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $this->assertAuthenticatedAs($dosen->user);
    }

    public function test_pengawas_bisa_login_dengan_nip(): void
    {
        $pengawas = $this->buatPengawas('Pengawas A', 'pengawas_a');
        $pengawas->update(['nip' => '198701234567890124']);

        $this->post(route('login.proses'), [
            'username' => '198701234567890124',
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $this->assertAuthenticatedAs($pengawas->user);
    }

    public function test_nip_berformat_spasi_titik_dan_strip_dikenali(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '198701234567890123']);

        $this->post(route('login.proses'), [
            'username' => '1987.0123-4567 8901 23',
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $this->assertAuthenticatedAs($dosen->user);
    }

    public function test_nip_berawalan_nol_tetap_dikenali(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '001234567890123456']);

        $this->post(route('login.proses'), [
            'username' => '001234567890123456',
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $this->assertAuthenticatedAs($dosen->user);
    }

    public function test_email_lama_tetap_bisa_login(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '198701234567890123']);

        $this->post(route('login.proses'), [
            'username' => $dosen->user->email,
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $this->assertAuthenticatedAs($dosen->user);
    }

    public function test_username_dicek_sebelum_nip(): void
    {
        $mahasiswa = $this->buatAkun('mahasiswa', '12345678');
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '12345678']);

        $this->post(route('login.proses'), [
            'username' => '12345678',
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $this->assertAuthenticatedAs($mahasiswa);
    }

    public function test_nip_tidak_dikenal_memberi_pesan_umum(): void
    {
        $this->post(route('login.proses'), [
            'username' => '999999999999999999',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_akun_nonaktif_dengan_nip_tetap_ditolak(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '198701234567890123']);
        $dosen->user->update(['is_active' => false]);

        $this->post(route('login.proses'), [
            'username' => '198701234567890123',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors(['username' => 'Akun Anda dinonaktifkan. Hubungi admin.']);

        $this->assertGuest();
    }

    public function test_nip_ganda_lintas_jenis_gagal_tertutup(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $pengawas = $this->buatPengawas('Pengawas A', 'pengawas_a');
        $dosen->update(['nip' => '12345678']);
        $pengawas->update(['nip' => '12345678']);

        $this->post(route('login.proses'), [
            'username' => '12345678',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_profil_yang_menunjuk_role_lain_tidak_membuka_akun(): void
    {
        $mahasiswa = $this->buatAkun('mahasiswa', '6304240001');
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['user_id' => $mahasiswa->id, 'nip' => '12345678']);

        $this->post(route('login.proses'), [
            'username' => '12345678',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_login_nip_tetap_mengirim_penanda_ganti_password(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '198701234567890123']);
        $dosen->user->update(['must_change_password' => true]);

        $this->post(route('login.proses'), [
            'username' => '198701234567890123',
            'password' => 'rahasia123',
        ])->assertSessionHas('ganti_password', true);
    }

    public function test_hash_password_lama_dinaikkan_setelah_login_berhasil(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');

        // Lewati cast 'hashed' agar hash berbiaya lama benar-benar tersimpan.
        DB::table('users')->where('id', $dosen->user->id)->update([
            'password' => password_hash('rahasia123', PASSWORD_BCRYPT, ['cost' => 12]),
        ]);
        $dosen->user->refresh();

        $hashLama = $dosen->user->password;
        $this->assertTrue(Hash::needsRehash($hashLama));

        $this->post(route('login.proses'), [
            'username' => 'dosen_a',
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $hashBaru = $dosen->user->fresh()->password;
        $this->assertNotSame($hashLama, $hashBaru);
        $this->assertFalse(Hash::needsRehash($hashBaru));
    }

    public function test_pembatas_per_ip_menolak_setelah_30_gagal(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->post(route('login.proses'), [
                'username' => 'tamu_'.$i,
                'password' => 'salah',
            ]);
        }

        $this->post(route('login.proses'), [
            'username' => 'tamu_31',
            'password' => 'salah',
        ])->assertSessionHasErrors('username');

        $this->assertStringContainsString(
            'Terlalu banyak percobaan',
            session('errors')->first('username')
        );
    }

    public function test_login_berhasil_tidak_menghapus_hitungan_gagal_ip(): void
    {
        $dosen = $this->buatDosen('Dosen A', 'dosen_a');
        $dosen->update(['nip' => '198701234567890123']);

        for ($i = 1; $i <= 29; $i++) {
            $this->post(route('login.proses'), [
                'username' => 'tamu_'.$i,
                'password' => 'salah',
            ]);
        }

        // Satu login sah tidak boleh menghapus jejak percobaan gagal dari IP yang sama.
        $this->post(route('login.proses'), [
            'username' => '198701234567890123',
            'password' => 'rahasia123',
        ])->assertRedirect(route('beranda'));

        $this->post(route('logout'));

        $this->post(route('login.proses'), [
            'username' => 'tamu_30',
            'password' => 'salah',
        ]);

        $this->post(route('login.proses'), [
            'username' => 'tamu_31',
            'password' => 'salah',
        ])->assertSessionHasErrors('username');

        $this->assertStringContainsString(
            'Terlalu banyak percobaan',
            session('errors')->first('username')
        );
    }

    public function test_halaman_login_menyebut_nip(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Username, Email, NIM, atau NIP');
    }
}
