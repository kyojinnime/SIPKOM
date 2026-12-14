<?php

namespace Tests\Feature;

use App\Models\DosenWali;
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

        $dosen = DosenWali::firstOrFail();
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
            ->assertSee('prodi_tambah')
            ->assertSee('Hari ini');

        $this->get(route('admin.log', ['aksi' => 'prodi_tambah']))
            ->assertOk()
            ->assertSee('prodi_tambah');

        $dosen = $this->buatAkun('dosen_wali', 'dosen_uji');
        $this->actingAs($dosen)->get(route('admin.log'))->assertForbidden();
    }

    public function test_filter_tanggal_memakai_rentang_dan_dibalik_bila_terbalik(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $lama = LogAktivitas::catat('prodi_tambah', null, null, ['nama_prodi' => 'TokenLamaUji']);
        $lama->forceFill(['created_at' => '2026-12-01 08:00:00'])->save();

        $baru = LogAktivitas::catat('prodi_tambah', null, null, ['nama_prodi' => 'TokenBaruUji']);
        $baru->forceFill(['created_at' => '2026-12-10 09:00:00'])->save();

        $this->get(route('admin.log', ['dari' => '2026-12-05', 'sampai' => '2026-12-11']))
            ->assertOk()
            ->assertSee('TokenBaruUji')
            ->assertDontSee('TokenLamaUji');

        // Rentang terbalik dibalik otomatis, bukan menghasilkan halaman kosong.
        $this->get(route('admin.log', ['dari' => '2026-12-11', 'sampai' => '2026-12-05']))
            ->assertOk()
            ->assertSee('TokenBaruUji')
            ->assertDontSee('TokenLamaUji');

        // Tanggal yang tidak ada (31 Februari) diabaikan; data lama tetap tampil.
        $this->get(route('admin.log', ['dari' => '2026-02-31']))
            ->assertOk()
            ->assertSee('TokenLamaUji');

        // Parameter berbentuk array tidak boleh memicu warning atau mengubah filter.
        $this->get(route('admin.log', ['aksi' => ['x'], 'user' => ['1'], 'dari' => ['2026-12-01']]))
            ->assertOk()
            ->assertSee('TokenLamaUji');
    }

    public function test_label_dan_nama_referensi_pada_perubahan_lengkap(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $periode = $this->buatPeriode('2026/2027', 'ganjil');
        $kelasLama = $this->buatKelas($periode, null, 'A', 2024);
        $kelasBaru = $this->buatKelas($periode, null, 'B', 2024);
        $mhs = $this->buatMahasiswa($kelasLama, '11111111', 'Mahasiswa Uji');

        LogAktivitas::catat('impor_pindah_kelas', $mhs,
            ['kelas_id' => $kelasLama->id], ['kelas_id' => $kelasBaru->id]);
        LogAktivitas::catat('periode_aktif', $periode, null, [
            'periode_id' => $periode->id, 'semester' => 'ganjil', 'tahun_ajaran' => '2026/2027',
        ]);
        LogAktivitas::catat('impor_koreksi_jam', $mhs, ['sisa' => 5], ['koreksi' => -2, 'total_pdf' => 3]);

        $this->get(route('admin.log'))
            ->assertOk()
            ->assertSee('A (2024)')
            ->assertSee('B (2024)')
            ->assertSee('Ganjil 2026/2027')
            ->assertSee('Import: koreksi jam')
            ->assertSee('Total PDF')
            ->assertSee('Periode diaktifkan')
            ->assertDontSee('Kelas Id')
            ->assertDontSee('Total Pdf');
    }

    public function test_nilai_panjang_tetap_utuh_di_rincian_perubahan(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $prodi = Prodi::create(['nama_prodi' => 'D3 Uji Panjang']);
        $panjang = str_repeat('Nama program studi yang sangat panjang ', 6);

        LogAktivitas::catat('prodi_ubah', $prodi, ['nama_prodi' => 'Lama'], ['nama_prodi' => $panjang]);

        $this->get(route('admin.log'))
            ->assertOk()
            ->assertSee('1 perubahan')
            ->assertSee('Rincian perubahan')
            ->assertSee($panjang);
    }
}
