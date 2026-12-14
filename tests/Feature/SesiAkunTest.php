<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SesiAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Reset/ganti password harus memutus sesi lain dan cookie "ingat saya". */
class SesiAkunTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    /** Satu baris sesi database untuk akun. */
    private function masukkanSesi(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id'            => $id,
            'user_id'       => $user->id,
            'ip_address'    => '127.0.0.1',
            'user_agent'    => 'uji',
            'payload'       => '',
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_reset_admin_memutus_sesi_dan_remember_token(): void
    {
        config(['session.driver' => 'database']);

        $admin = $this->buatAkun('admin', 'admin_uji');
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $akun = $pengawas->user;

        $akun->forceFill(['remember_token' => 'token-lama'])->save();
        $this->masukkanSesi($akun, 'sesi-lama');

        $this->actingAs($admin)
            ->patchJson(route('admin.akun.reset', ['tipe' => 'pengawas', 'id' => $pengawas->id]))
            ->assertOk();

        $this->assertNull($akun->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lama']);
        $this->assertTrue(Hash::check(config('sipkom.password_awal'), $akun->fresh()->password));
        $this->assertTrue($akun->fresh()->must_change_password);
    }

    public function test_nonaktif_memutus_sesi_dan_remember_token(): void
    {
        config(['session.driver' => 'database']);

        $admin = $this->buatAkun('admin', 'admin_uji');
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $akun = $pengawas->user;

        $akun->forceFill(['remember_token' => 'token-lama'])->save();
        $this->masukkanSesi($akun, 'sesi-pengawas');

        $this->actingAs($admin)
            ->patchJson(route('admin.akun.toggle', ['tipe' => 'pengawas', 'id' => $pengawas->id]))
            ->assertOk();

        $this->assertFalse($akun->fresh()->is_active);
        $this->assertNull($akun->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-pengawas']);
    }

    public function test_ganti_password_sendiri_memutus_sesi_lain_dan_remember_token(): void
    {
        config(['session.driver' => 'database']);

        $akun = $this->buatAkun('admin', 'admin_uji');
        $akun->forceFill(['remember_token' => 'token-lama'])->save();
        $this->masukkanSesi($akun, 'sesi-lain');

        $this->actingAs($akun)->putJson(route('akun.password'), [
            'password_lama'              => 'rahasia123',
            'password_baru'              => 'passwordBaru123',
            'password_baru_confirmation' => 'passwordBaru123',
        ])->assertOk();

        $this->assertNull($akun->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain']);
        $this->assertTrue(Hash::check('passwordBaru123', $akun->fresh()->password));
    }

    public function test_reset_mahasiswa_memutus_sesi_dan_remember_token(): void
    {
        config(['session.driver' => 'database']);

        $admin = $this->buatAkun('admin', 'admin_uji');
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 0, true);
        $akun = $mhs->user;

        $akun->forceFill(['remember_token' => 'token-lama'])->save();
        $this->masukkanSesi($akun, 'sesi-mahasiswa');

        $this->actingAs($admin)
            ->patchJson(route('kompen.reset', $mhs->id))
            ->assertOk();

        $this->assertNull($akun->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-mahasiswa']);
        $this->assertTrue(Hash::check(config('sipkom.password_awal'), $akun->fresh()->password));
    }

    public function test_sesi_yang_dikecualikan_tetap_ada(): void
    {
        config(['session.driver' => 'database']);

        $akun = $this->buatAkun('admin', 'admin_uji');
        $akun->forceFill(['remember_token' => 'token-lama'])->save();
        $this->masukkanSesi($akun, 'sesi-sekarang');
        $this->masukkanSesi($akun, 'sesi-lain');

        SesiAkun::putuskan($akun, 'sesi-sekarang');

        $this->assertNull($akun->fresh()->remember_token);
        $this->assertDatabaseHas('sessions', ['id' => 'sesi-sekarang']);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain']);
    }
}
