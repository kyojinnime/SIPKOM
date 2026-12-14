<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Header keamanan dan pesan status pada halaman autentikasi. */
class HeaderKeamananTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_halaman_login_mengirim_header_keamanan(): void
    {
        $respon = $this->get(route('login'));

        $respon->assertOk();
        $respon->assertHeader('X-Content-Type-Options', 'nosniff');
        $respon->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $respon->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $respon->assertHeaderMissing('X-Powered-By');

        $csp = (string) $respon->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString('https://fonts.googleapis.com', $csp);

        $this->assertStringContainsString('no-store', (string) $respon->headers->get('Cache-Control'));
    }

    public function test_pesan_sukses_reset_password_tampil_di_halaman_login(): void
    {
        $this->withSession([
            'status' => 'Password berhasil diubah. Silakan masuk dengan password baru.',
        ])->get(route('login'))
            ->assertOk()
            ->assertSee('Password berhasil diubah');
    }

    public function test_halaman_setelah_login_tidak_disimpan_di_cache_browser(): void
    {
        $admin = $this->buatAkun('admin', 'admin_cache');

        // Tanpa periode pun halaman tetap tampil; yang diperiksa adalah header cache-nya.
        $respon = $this->actingAs($admin)->get(route('kompen.index'));

        $respon->assertOk();
        $this->assertStringContainsString('no-store', (string) $respon->headers->get('Cache-Control'));
    }

    public function test_halaman_publik_tetap_boleh_disimpan_di_cache(): void
    {
        $respon = $this->get(route('beranda'));

        $respon->assertOk();
        $this->assertStringNotContainsString('no-store', (string) $respon->headers->get('Cache-Control'));
    }
}
