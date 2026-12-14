<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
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

    public function test_cari_pesan_berdasarkan_email_dan_isi(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        PesanKonsultasi::create(['email' => 'ani@uji.test', 'pertanyaan' => 'Cara mengajukan kompen?']);
        PesanKonsultasi::create(['email' => 'budi@uji.test', 'pertanyaan' => 'Jadwal ruang minggu ini']);

        $this->actingAs($admin)->get(route('admin.pesan.index', ['q' => 'ani@']))
            ->assertOk()
            ->assertSee('Cara mengajukan kompen?')
            ->assertDontSee('budi@uji.test');

        $this->actingAs($admin)->get(route('admin.pesan.index', ['q' => 'ruang']))
            ->assertOk()
            ->assertSee('Jadwal ruang minggu ini')
            ->assertDontSee('ani@uji.test');
    }

    public function test_cari_tidak_menganggap_wildcard_sebagai_pola(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Pesan pertama']);
        PesanKonsultasi::create(['email' => 'b@uji.test', 'pertanyaan' => 'Pesan kedua']);

        // "%" dibuang dari kata kunci, jadi pencarian kosong dan semua pesan tampil.
        $this->actingAs($admin)->get(route('admin.pesan.index', ['q' => '%']))
            ->assertOk()
            ->assertSee('Pesan pertama')
            ->assertSee('Pesan kedua');
    }

    public function test_kata_kunci_array_tidak_menyebabkan_500(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Halo']);

        $this->actingAs($admin)
            ->get(route('admin.pesan.index', ['q' => ['bukan', 'teks']]))
            ->assertOk()
            ->assertSee('Halo');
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

    public function test_tandai_satu_pesan_ikut_menandai_notifikasi_terkait(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $adminLain = $this->buatAkun('admin', 'admin_dua');
        $pesan = PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Halo']);
        $tautan = route('admin.pesan.index', [], false).'#pesan-'.$pesan->id;

        $notif = Notifikasi::create([
            'user_id' => $admin->id, 'jenis' => 'pesan_konsultasi', 'judul' => 'Pesan baru', 'tautan' => $tautan,
        ]);
        $notifAdminLain = Notifikasi::create([
            'user_id' => $adminLain->id, 'jenis' => 'pesan_konsultasi', 'judul' => 'Pesan baru', 'tautan' => $tautan,
        ]);
        $notifJenisLain = Notifikasi::create([
            'user_id' => $admin->id, 'jenis' => 'pengajuan_kompen', 'judul' => 'Pengajuan baru', 'tautan' => '/lain',
        ]);

        $this->actingAs($admin)
            ->patchJson(route('admin.pesan.dibaca', $pesan->id))
            ->assertOk()
            ->assertJsonPath('jumlahNotif', 1);

        $this->assertNotNull($notif->fresh()->dibaca_pada);
        $this->assertNull($notifAdminLain->fresh()->dibaca_pada);
        $this->assertNull($notifJenisLain->fresh()->dibaca_pada);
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

    public function test_tandai_semua_pesan_ikut_menandai_notifikasi_pesan(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $adminLain = $this->buatAkun('admin', 'admin_dua');
        PesanKonsultasi::create(['email' => 'a@uji.test', 'pertanyaan' => 'Satu']);
        PesanKonsultasi::create(['email' => 'b@uji.test', 'pertanyaan' => 'Dua']);

        $notifPesan = Notifikasi::create([
            'user_id' => $admin->id, 'jenis' => 'pesan_konsultasi', 'judul' => 'Pesan baru', 'tautan' => '/admin/pesan#pesan-1',
        ]);
        $notifAdminLain = Notifikasi::create([
            'user_id' => $adminLain->id, 'jenis' => 'pesan_konsultasi', 'judul' => 'Pesan baru', 'tautan' => '/admin/pesan#pesan-1',
        ]);
        $notifJenisLain = Notifikasi::create([
            'user_id' => $admin->id, 'jenis' => 'pengajuan_kompen', 'judul' => 'Pengajuan baru', 'tautan' => '/lain',
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.pesan.dibaca_semua'))
            ->assertOk()
            ->assertJsonPath('jumlahNotif', 1);

        $this->assertNotNull($notifPesan->fresh()->dibaca_pada);
        $this->assertNull($notifAdminLain->fresh()->dibaca_pada);
        $this->assertNull($notifJenisLain->fresh()->dibaca_pada);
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
