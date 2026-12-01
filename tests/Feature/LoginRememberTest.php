<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Checkbox "Ingat saya" pada halaman masuk memakai cookie remember Laravel. */
class LoginRememberTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_centang_ingat_saya_membuat_cookie_remember(): void
    {
        $akun = $this->buatAkun('dosen_wali', 'dosen_uji');

        $respon = $this->post(route('login.proses'), [
            'username' => $akun->username,
            'password' => 'rahasia123',
            'remember' => '1',
        ]);

        $respon->assertRedirect(route('beranda'));

        $namaCookie = collect($respon->headers->getCookies())->map->getName();
        $this->assertTrue(
            $namaCookie->contains(fn (string $nama) => str_starts_with($nama, 'remember_')),
            'Cookie remember tidak ditemukan pada respons login.'
        );
        $this->assertNotNull($akun->fresh()->remember_token);
    }

    public function test_tanpa_centang_tidak_membuat_cookie_remember(): void
    {
        $akun = $this->buatAkun('dosen_wali', 'dosen_uji');

        $respon = $this->post(route('login.proses'), [
            'username' => $akun->username,
            'password' => 'rahasia123',
        ]);

        $respon->assertRedirect(route('beranda'));

        $namaCookie = collect($respon->headers->getCookies())->map->getName();
        $this->assertFalse(
            $namaCookie->contains(fn (string $nama) => str_starts_with($nama, 'remember_')),
            'Cookie remember tidak boleh dibuat tanpa centang "Ingat saya".'
        );
        $this->assertNull($akun->fresh()->remember_token);
    }
}
