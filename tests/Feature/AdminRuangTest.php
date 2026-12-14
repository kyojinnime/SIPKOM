<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use App\Models\Ruang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Admin mengisi detail ruang dari halaman Kelola Ruang. */
class AdminRuangTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function admin(): User
    {
        return $this->buatAkun('admin', 'admin_uji');
    }

    public function test_admin_menambah_ruang_lengkap_dengan_foto(): void
    {
        Storage::fake('public');
        $utama = $this->buatPengawas('Pengawas Satu', 'p1');
        $kedua = $this->buatPengawas('Pengawas Dua', 'p2');
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.store'), [
            'nama_ruang'       => 'Lab Lengkap',
            'pengawas_id'      => $utama->id,
            'pengawas_kedua_id' => $kedua->id,
            'jenis_pekerjaan'  => ['Instal OS', 'Cek Jaringan'],
            'deskripsi'        => 'Ruang lengkap.',
            'kuota'            => 8,
            'foto'             => UploadedFile::fake()->image('ruang.png', 300, 200),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $ruang = Ruang::where('nama_ruang', 'Lab Lengkap')->firstOrFail();
        $this->assertSame(['Instal OS', 'Cek Jaringan'], $ruang->jenis_pekerjaan);
        $this->assertSame('Ruang lengkap.', $ruang->deskripsi);
        $this->assertSame(8, (int) $ruang->kuota);
        $this->assertTrue($ruang->aktif);
        $this->assertFalse($ruang->status_tersedia);
        Storage::disk('public')->assertExists($ruang->foto);

        $log = LogAktivitas::where('aksi', 'ruang_tambah')->latest('id')->firstOrFail();
        $this->assertSame('Lab Lengkap', $log->nilai_baru['nama_ruang']);
        $this->assertSame(8, $log->nilai_baru['kuota']);
        $this->assertSame($ruang->foto, $log->nilai_baru['foto']);
    }

    public function test_admin_mengubah_isi_ruang_dan_mengganti_foto(): void
    {
        Storage::fake('public');
        $utama = $this->buatPengawas('Pengawas Satu', 'p1');
        $ruang = $this->buatRuang($utama, null, [
            'nama_ruang'     => 'Lab Lama',
            'foto'           => 'ruang/lama.png',
            'jenis_pekerjaan' => ['Instal OS'],
            'deskripsi'      => 'Lama',
            'kuota'          => 4,
        ]);
        Storage::disk('public')->put('ruang/lama.png', 'lama');
        $this->actingAs($this->admin());

        // Browser mengirim multipart sebagai POST + _method=PUT; PHP tidak mem-parse PUT.
        $this->post(route('admin.ruang.update', $ruang->id), [
            '_method'          => 'PUT',
            'nama_ruang'       => 'Lab Baru',
            'pengawas_id'      => $utama->id,
            'pengawas_kedua_id' => null,
            'jenis_pekerjaan'  => ['Cek Jaringan'],
            'deskripsi'        => 'Baru',
            'kuota'            => 9,
            'foto'             => UploadedFile::fake()->image('baru.png', 300, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        $ruang->refresh();
        $this->assertSame('Lab Baru', $ruang->nama_ruang);
        $this->assertSame(['Cek Jaringan'], $ruang->jenis_pekerjaan);
        $this->assertSame('Baru', $ruang->deskripsi);
        $this->assertSame(9, (int) $ruang->kuota);
        Storage::disk('public')->assertExists($ruang->foto);
        Storage::disk('public')->assertMissing('ruang/lama.png');

        $log = LogAktivitas::where('aksi', 'ruang_ubah')->latest('id')->firstOrFail();
        $this->assertSame(4, $log->nilai_lama['kuota']);
        $this->assertSame(9, $log->nilai_baru['kuota']);
        $this->assertSame('Lama', $log->nilai_lama['deskripsi']);
        $this->assertSame('Baru', $log->nilai_baru['deskripsi']);
    }

    public function test_admin_boleh_menambah_ruang_tanpa_detail_opsional(): void
    {
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.store'), [
            'nama_ruang'  => 'Lab Minimal',
            'pengawas_id' => $pengawas->id,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $ruang = Ruang::where('nama_ruang', 'Lab Minimal')->firstOrFail();
        $this->assertNull($ruang->kuota);
        $this->assertNull($ruang->deskripsi);
        $this->assertNull($ruang->foto);
    }

    public function test_foto_lama_di_folder_public_tidak_ikut_dihapus(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['foto' => 'images/ruang-contoh.png']);
        Storage::disk('public')->put('images/ruang-contoh.png', 'contoh');
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.update', $ruang->id), [
            '_method'     => 'PUT',
            'nama_ruang'  => $ruang->nama_ruang,
            'pengawas_id' => $pengawas->id,
            'foto'        => UploadedFile::fake()->image('baru.png', 300, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertExists('images/ruang-contoh.png');
    }

    public function test_admin_bisa_menghapus_foto_ruang(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $ruang = $this->buatRuang($pengawas, null, [
            'nama_ruang' => 'Lab Berfoto',
            'foto'       => 'ruang/lama.png',
        ]);
        Storage::disk('public')->put('ruang/lama.png', 'lama');
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.update', $ruang->id), [
            '_method'     => 'PUT',
            'nama_ruang'  => $ruang->nama_ruang,
            'pengawas_id' => $pengawas->id,
            'hapus_foto'  => '1',
        ], ['Accept' => 'application/json'])->assertOk();

        $ruang->refresh();
        $this->assertNull($ruang->foto);
        Storage::disk('public')->assertMissing('ruang/lama.png');
        $this->assertSame('ruang/lama.png', LogAktivitas::where('aksi', 'ruang_ubah')->latest('id')->value('nilai_lama')['foto']);
    }

    public function test_detail_ruang_divalidasi(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.store'), [
            'nama_ruang'      => 'Lab Validasi',
            'pengawas_id'     => $pengawas->id,
            'jenis_pekerjaan' => [str_repeat('a', 51)],
            'foto'            => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['jenis_pekerjaan.0', 'foto']);
    }

    public function test_foto_terlalu_besar_ditolak(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.store'), [
            'nama_ruang'  => 'Lab Foto Raksasa',
            'pengawas_id' => $pengawas->id,
            'foto'        => UploadedFile::fake()->image('raksasa.png', 6001, 10),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('foto');
    }

    public function test_halaman_kelola_ruang_menampilkan_field_detail_dan_foto(): void
    {
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $this->buatRuang($pengawas, null, [
            'nama_ruang'      => 'Lab Tampil',
            'foto'            => 'images/ruang-contoh.png',
            'jenis_pekerjaan' => ['Instal OS'],
            'deskripsi'       => 'Deskripsi uji',
            'kuota'           => 7,
        ]);
        $this->actingAs($this->admin());

        $this->get(route('admin.ruang.index'))
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('Foto Ruang', false)
            ->assertSee('Jenis Pekerjaan', false)
            ->assertSee('Kuota Bawaan', false)
            ->assertSee('avatar--foto', false)
            ->assertSee('data-deskripsi="Deskripsi uji"', false)
            ->assertSee('data-status="tutup"', false)
            ->assertSee('data-tab="buka"', false)
            ->assertSee('Tanpa Kuota', false)
            ->assertSee('Hapus foto saat ini', false)
            ->assertSee('Operasional', false);
    }

    public function test_admin_tidak_bisa_memakai_nama_ruang_yang_sudah_ada(): void
    {
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Ada']);
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.store'), [
            'nama_ruang'  => 'Lab Ada',
            'pengawas_id' => $pengawas->id,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nama_ruang');
    }

    public function test_ubah_ruang_tidak_ada_tetap_404_walau_nama_duplikat(): void
    {
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Ada']);
        $this->actingAs($this->admin());

        $this->putJson(route('admin.ruang.update', 999999), [
            'nama_ruang'  => 'Lab Ada',
            'pengawas_id' => $pengawas->id,
        ])->assertNotFound();
    }

    public function test_admin_tidak_bisa_menugaskan_pengawas_nonaktif(): void
    {
        $pengawas = $this->buatPengawas('Pengawas Nonaktif', 'p1');
        $pengawas->user->update(['is_active' => false]);
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.store'), [
            'nama_ruang'  => 'Lab Pengawas Nonaktif',
            'pengawas_id' => $pengawas->id,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pengawas_id');
    }

    public function test_admin_bisa_mengubah_isi_ruang_nonaktif(): void
    {
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['aktif' => false]);
        $this->actingAs($this->admin());

        $this->post(route('admin.ruang.update', $ruang->id), [
            '_method'     => 'PUT',
            'nama_ruang'  => 'Lab Nonaktif Baru',
            'pengawas_id' => $pengawas->id,
            'kuota'       => 6,
        ], ['Accept' => 'application/json'])->assertOk();

        $ruang->refresh();
        $this->assertSame('Lab Nonaktif Baru', $ruang->nama_ruang);
        $this->assertSame(6, (int) $ruang->kuota);
        $this->assertFalse($ruang->aktif);
    }
}
