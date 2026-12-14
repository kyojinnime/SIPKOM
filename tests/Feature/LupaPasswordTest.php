<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordSipkom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Lupa password: tautan email untuk admin/pengawas/dosen, petunjuk manual untuk mahasiswa. */
class LupaPasswordTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_dosen_wali_menerima_tautan_reset_lewat_email(): void
    {
        Notification::fake();

        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $dosen->user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        Notification::assertSentTo($dosen->user, ResetPasswordSipkom::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $dosen->user->email]);
    }

    public function test_dosen_wali_bisa_meminta_reset_dengan_nip(): void
    {
        Notification::fake();

        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');
        $dosen->update(['nip' => '198701234567890123']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => '1987.0123-4567 8901 23'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        Notification::assertSentTo($dosen->user, ResetPasswordSipkom::class);
    }

    public function test_mahasiswa_tidak_menerima_email_dan_diarahkan_ke_dosen_wali(): void
    {
        Notification::fake();

        $mahasiswa = $this->buatAkun('mahasiswa', '4301012345');

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => '4301012345'])
            ->assertSessionHas('status', fn (string $pesan) => str_contains($pesan, 'dosen wali atau admin'));

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => '4301012345']);
    }

    public function test_akun_tanpa_email_diarahkan_ke_admin(): void
    {
        Notification::fake();

        // Akun admin bawaan seeder masih memakai email contoh, bukan alamat sungguhan
        $admin = $this->buatAkun('admin', 'admin_uji');
        $admin->update(['email' => 'admin@sipkom.local']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $admin->username])
            ->assertSessionHas('status', fn (string $pesan) => str_contains($pesan, 'dosen wali atau admin'));

        Notification::assertNothingSent();
    }

    public function test_email_tidak_dikenal_tetap_mendapat_pesan_umum(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'tidak.ada@uji.test'])
            ->assertSessionHas('status', fn (string $pesan) => str_contains($pesan, 'Jika akun terdaftar'));

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'tidak.ada@uji.test']);
    }

    public function test_akun_nonaktif_tetap_mendapat_pesan_umum(): void
    {
        Notification::fake();

        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');
        $dosen->user->update(['is_active' => false]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $dosen->user->email])
            ->assertSessionHas('status', fn (string $pesan) => str_contains($pesan, 'Jika akun terdaftar'));

        Notification::assertNothingSent();
    }

    public function test_email_reset_benar_benar_dirender_dan_dikirim(): void
    {
        // Tanpa Notification::fake: mailer 'array' pada phpunit.xml merender view email sungguhan,
        // jadi galat Blade/HTML pada email ikut tertangkap di sini.
        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');

        $this->post(route('password.email'), ['email' => $dosen->user->email])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $dosen->user->email]);
    }

    public function test_token_valid_mengubah_password(): void
    {
        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');
        $token = Password::broker()->createToken($dosen->user);

        $this->post(route('password.store'), [
            'token'                 => $token,
            'email'                 => $dosen->user->email,
            'password'              => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertRedirect(route('login'));

        $akun = $dosen->user->fresh();
        $this->assertTrue(Hash::check('passwordbaru123', $akun->password));
        $this->assertFalse($akun->must_change_password);
        $this->assertNull($akun->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $dosen->user->email]);
    }

    public function test_token_salah_ditolak_dan_password_tetap(): void
    {
        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');

        $this->from(route('password.reset', ['token' => 'token-palsu', 'email' => $dosen->user->email]))
            ->post(route('password.store'), [
                'token'                 => 'token-palsu',
                'email'                 => $dosen->user->email,
                'password'              => 'passwordbaru123',
                'password_confirmation' => 'passwordbaru123',
            ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('rahasia123', $dosen->user->fresh()->password));
    }

    public function test_password_awal_ditolak(): void
    {
        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');
        $token = Password::broker()->createToken($dosen->user);

        $this->from(route('password.reset', ['token' => $token, 'email' => $dosen->user->email]))
            ->post(route('password.store'), [
                'token'                 => $token,
                'email'                 => $dosen->user->email,
                'password'              => config('sipkom.password_awal'),
                'password_confirmation' => config('sipkom.password_awal'),
            ])->assertSessionHasErrors('password');
    }

    public function test_permintaan_berulang_dibatasi(): void
    {
        Notification::fake();

        // Enam akun berbeda agar pembatas per akun dari broker tidak ikut teruji di sini
        foreach (range(1, 6) as $nomor) {
            $dosen = $this->buatDosen('Dosen ' . $nomor, 'dosen_' . $nomor);

            $this->post(route('password.email'), ['email' => $dosen->user->email]);
        }

        $this->post(route('password.email'), ['email' => 'dosen_6@uji.test'])->assertStatus(429);
    }
}
