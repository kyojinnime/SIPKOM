<?php

namespace Tests\Feature;

use App\Models\PesanKonsultasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Kotak masuk pesan konsultasi di area admin. */
class PesanAdminTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_admin_melihat_daftar_pesan(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Pertanyaan pertama']);
        PesanKonsultasi::create(['email' => 'b@uji.test', 'pertanyaan' => 'Pertanyaan kedua']);

        $this->actingAs($admin)->get(route('admin.pesan.index'))
            ->assertOk()
            ->assertSee('Pertanyaan pertama')
            ->assertSee('a@uji.test');
    }

    public function test_filter_belum_dibaca(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        PesanKonsultasi::create(['email' => 'baru@uji.test', 'pertanyaan' => 'Masih baru', 'sudah_dibaca' => false]);
        PesanKonsultasi::create(['email' => 'lama@uji.test', 'pertanyaan' => 'Sudah lama', 'sudah_dibaca' => true]);

        $this->actingAs($admin)->get(route('admin.pesan.index', ['filter' => 'belum']))
            ->assertOk()
            ->assertSee('Masih baru')
            ->assertDontSee('Sudah lama');
    }

    public function test_tandai_satu_pesan_dibaca(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $pesan = PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Halo', 'sudah_dibaca' => false]);

        $this->actingAs($admin)
            ->patchJson(route('admin.pesan.dibaca', $pesan->id))
            ->assertOk()
            ->assertJsonPath('jumlahBaru', 0);

        $this->assertTrue((bool) $pesan->fresh()->sudah_dibaca);
    }

    public function test_tandai_semua_pesan_dibaca(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Satu', 'sudah_dibaca' => false]);
        PesanKonsultasi::create(['email' => 'b@uji.test', 'pertanyaan' => 'Dua', 'sudah_dibaca' => false]);

        $this->actingAs($admin)
            ->postJson(route('admin.pesan.dibaca_semua'))
            ->assertOk()
            ->assertJsonPath('jumlahBaru', 0);

        $this->assertSame(0, PesanKonsultasi::where('sudah_dibaca', false)->count());
    }

    public function test_dashboard_admin_menghitung_pesan_baru(): void
    {
        $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Halo', 'sudah_dibaca' => false]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('pesanBaru', 1)
            ->assertSee('Pesan belum dibaca');
    }

    public function test_peran_lain_ditolak(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        $this->actingAs($pengawas->user)->get(route('admin.pesan.index'))->assertForbidden();

        // Tamu (setelah sesi pengawas diakhiri) diarahkan ke halaman login oleh middleware auth
        Auth::logout();
        $this->get(route('admin.pesan.index'))->assertRedirect(route('login'));
    }
}
