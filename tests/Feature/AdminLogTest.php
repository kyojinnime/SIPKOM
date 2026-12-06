<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\Ruang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

class AdminLogTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function admin(): User
    {
        return $this->buatAkun('admin', 'admin_uji');
    }

    public function test_crud_master_data_admin_tercatat(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->post(route('admin.prodi.store'), ['nama_prodi' => 'D3 Teknik Informatika'])
            ->assertStatus(201);
        $prodi = Prodi::firstOrFail();
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'prodi_tambah', 'subjek_id' => $prodi->id, 'user_id' => $admin->id,
        ]);

        $this->buatPeriode('2025/2026', 'genap');
        $this->post(route('admin.kelas.store'), [
            'prodi_id' => $prodi->id, 'angkatan' => 2024, 'nama_kelas' => 'A',
        ])->assertStatus(201);
        $kelas = Kelas::firstOrFail();
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'kelas_tambah', 'subjek_id' => $kelas->id, 'user_id' => $admin->id,
        ]);

        $this->post(route('admin.periode.store'), [
            'tahun_ajaran' => '2026/2027', 'semester' => 'ganjil',
        ])->assertStatus(201);
        $periode = Periode::where('tahun_ajaran', '2026/2027')->firstOrFail();
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'periode_tambah', 'subjek_id' => $periode->id, 'user_id' => $admin->id,
        ]);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->post(route('admin.ruang.store'), [
            'nama_ruang' => 'Lab Baru', 'pengawas_id' => $pengawas->id,
        ])->assertStatus(201);
        $ruang = Ruang::where('nama_ruang', 'Lab Baru')->firstOrFail();
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'ruang_tambah', 'subjek_id' => $ruang->id, 'user_id' => $admin->id,
        ]);
    }

    public function test_gagal_menulis_log_membatalkan_perubahan_master(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        LogAktivitas::creating(function () {
            throw new \RuntimeException('log gagal');
        });

        try {
            $this->withoutExceptionHandling()
                ->post(route('admin.prodi.store'), ['nama_prodi' => 'D3 Gagal']);
            $this->fail('Exception log seharusnya dilempar.');
        } catch (\RuntimeException $e) {
            $this->assertSame('log gagal', $e->getMessage());
        } finally {
            LogAktivitas::flushEventListeners();
        }

        $this->assertSame(0, Prodi::count());
    }

    public function test_aksi_akun_tercatat_tanpa_password(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->post(route('admin.akun.simpan', ['tipe' => 'dosen']), [
            'nama' => 'Dosen Baru', 'email' => 'dosen.baru@uji.test', 'nip' => '12345678',
        ])->assertStatus(201);

        $dosen = \App\Models\DosenWali::firstOrFail();
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'akun_tambah', 'subjek_id' => $dosen->id, 'user_id' => $admin->id,
        ]);

        $this->patch(route('admin.akun.reset', ['tipe' => 'dosen', 'id' => $dosen->id]))
            ->assertOk();

        $log = LogAktivitas::where('aksi', 'akun_reset')->firstOrFail();
        $this->assertStringNotContainsString(
            (string) config('sipkom.password_awal'),
            json_encode([$log->nilai_lama, $log->nilai_baru])
        );
    }

    public function test_perubahan_tampil_sebagai_label_bukan_json_mentah(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $prodi = Prodi::create(['nama_prodi' => 'D4 Uji']);
        LogAktivitas::catat('prodi_ubah', $prodi,
            ['nama_prodi' => 'D3 Uji'], ['nama_prodi' => 'D4 Uji']);

        $this->get(route('admin.log'))
            ->assertOk()
            ->assertSee('Program studi diubah')
            ->assertSee('D3 Uji')
            ->assertSee('D4 Uji')
            ->assertDontSee('{"nama_prodi"', false);

        // Filter tanggal rusak diabaikan, bukan menyebabkan error 500
        $this->get(route('admin.log', ['dari' => 'bukan-tanggal', 'sampai' => '2026-13-99']))
            ->assertOk();
    }

    public function test_halaman_log_hanya_admin_dan_bisa_difilter(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        LogAktivitas::catat('prodi_tambah', null, null, ['nama_prodi' => 'D3 Uji']);

        $this->get(route('admin.log'))
            ->assertOk()
            ->assertSee('Log Aktivitas')
            ->assertSee('prodi_tambah');

        $this->get(route('admin.log', ['aksi' => 'prodi_tambah']))
            ->assertOk()
            ->assertSee('prodi_tambah');

        $dosen = $this->buatAkun('dosen_wali', 'dosen_uji');
        $this->actingAs($dosen)->get(route('admin.log'))->assertForbidden();
    }
}
