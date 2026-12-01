<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** Smoke test browser: halaman publik tampil dan login menolak kredensial salah. */
class HalamanPublikTest extends DuskTestCase
{
    public function test_beranda_tampil_di_browser(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/')
                ->assertSee('SIPKOM')
                ->assertPresent('#lokasi-kompen')
                ->assertPresent('footer');
        });
    }

    public function test_login_menolak_kredensial_salah(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login')
                ->type('username', 'pengguna_tidak_ada')
                ->type('password', 'password_salah')
                ->press('[data-kirim]')
                ->waitFor('[data-galat]')
                ->assertPathIs('/login')
                ->assertSee('Username atau password salah.');
        });
    }
}
