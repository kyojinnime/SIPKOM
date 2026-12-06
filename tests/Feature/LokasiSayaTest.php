<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** W2 Lokasi Kompensasi Saya (T2). */
class LokasiSayaTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_halaman_hanya_menampilkan_ruang_yang_dipegang(): void
    {
        $utama = $this->buatPengawas('Pengawas Utama', 'utama');
        $lain  = $this->buatPengawas('Pengawas Lain', 'lain');

        $this->buatRuang($utama, null, ['nama_ruang' => 'Lab Saya']);
        $this->buatRuang($lain, null, ['nama_ruang' => 'Lab Orang']);

        $this->actingAs($utama->user)->get(route('pengawas.lokasi'))
            ->assertOk()
            ->assertSee('Lab Saya')
            ->assertDontSee('Lab Orang');
    }

    public function test_ruang_utama_dan_kedua_sama_sama_tampil(): void
    {
        $utama = $this->buatPengawas('Pengawas Utama', 'utama');
        $kedua = $this->buatPengawas('Pengawas Kedua', 'kedua');

        $this->buatRuang($utama, $kedua, ['nama_ruang' => 'Lab Bersama']);

        $this->actingAs($kedua->user)->get(route('pengawas.lokasi'))
            ->assertOk()
            ->assertSee('Lab Bersama')
            ->assertSee('Pengawas Kedua');
    }

    public function test_ubah_isi_ruang_dan_tercatat_di_log(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->actingAs($pengawas->user);

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), [
            'jenis_pekerjaan' => ['Instal OS', 'Perawatan Jaringan'],
            'deskripsi'       => 'Bawa alat sendiri.',
            'kuota'           => 8,
        ])->assertOk();

        $ruang->refresh();
        $this->assertSame(['Instal OS', 'Perawatan Jaringan'], $ruang->jenis_pekerjaan);
        $this->assertSame('Bawa alat sendiri.', $ruang->deskripsi);
        $this->assertSame(8, $ruang->kuota);
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'ruang_ubah', 'subjek_id' => $ruang->id]);
    }

    public function test_kuota_minimal_satu_dan_maksimal_10_tag(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->actingAs($pengawas->user);

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), ['kuota' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('kuota');

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota' => 5,
            'jenis_pekerjaan' => array_map(fn ($i) => "Tag {$i}", range(1, 11)),
        ])->assertStatus(422)->assertJsonValidationErrors('jenis_pekerjaan');
    }

    public function test_ruang_nonaktif_menolak_ubah(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['aktif' => false]);
        $this->actingAs($pengawas->user);

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), ['kuota' => 5])
            ->assertStatus(409);
    }

    public function test_buka_butuh_kuota_dan_ruang_aktif(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->actingAs($pengawas->user);

        // Kuota kosong: ditolak
        $kosong = $this->buatRuang($pengawas, null, ['kuota' => null]);
        $this->patchJson(route('pengawas.lokasi.status', $kosong->id), ['tersedia' => true])
            ->assertStatus(422);
        $this->assertFalse($kosong->fresh()->status_tersedia);

        // Ruang nonaktif: ditolak
        $nonaktif = $this->buatRuang($pengawas, null, ['aktif' => false]);
        $this->patchJson(route('pengawas.lokasi.status', $nonaktif->id), ['tersedia' => true])
            ->assertStatus(409);

        // Normal: berhasil, lalu tutup berhasil
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 5]);
        $this->patchJson(route('pengawas.lokasi.status', $ruang->id), ['tersedia' => true])->assertOk();
        $this->assertTrue($ruang->fresh()->status_tersedia);

        $this->patchJson(route('pengawas.lokasi.status', $ruang->id), ['tersedia' => false])->assertOk();
        $this->assertFalse($ruang->fresh()->status_tersedia);
    }

    public function test_pengawas_ruang_lain_ditolak(): void
    {
        $pemilik = $this->buatPengawas('Pemilik', 'pemilik');
        $lain    = $this->buatPengawas('Lain', 'lain');
        $ruang   = $this->buatRuang($pemilik);

        $this->actingAs($lain->user);

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), ['kuota' => 5])
            ->assertForbidden();
        $this->patchJson(route('pengawas.lokasi.status', $ruang->id), ['tersedia' => true])
            ->assertForbidden();
    }

    public function test_unggah_foto_ruang_mengganti_foto_lama(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['foto' => 'ruang/lama.png']);
        Storage::disk('public')->put('ruang/lama.png', 'lama');

        $this->actingAs($pengawas->user)->put(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota' => 5,
            'foto'  => UploadedFile::fake()->image('baru.png', 300, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        $baru = $ruang->fresh()->foto;
        $this->assertNotSame('ruang/lama.png', $baru);
        Storage::disk('public')->assertExists($baru);
        Storage::disk('public')->assertMissing('ruang/lama.png');
    }

    /**
     * Regresi: browser mengirim multipart sebagai POST + _method=PUT karena PHP
     * tidak mem-parse body multipart pada PUT (gejala: 419 CSRF token mismatch).
     */
    public function test_ubah_lewat_post_method_spoof_dengan_foto(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        $this->actingAs($pengawas->user)->post(route('pengawas.lokasi.ubah', $ruang->id), [
            '_method' => 'PUT',
            'kuota' => 6,
            'deskripsi' => 'Lewat method spoof',
            'foto' => UploadedFile::fake()->image('spoof.png', 300, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        $ruang->refresh();
        $this->assertSame(6, $ruang->kuota);
        $this->assertSame('Lewat method spoof', $ruang->deskripsi);
        Storage::disk('public')->assertExists($ruang->foto);
    }

    public function test_foto_lama_di_folder_public_tidak_ikut_dihapus(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        // Data contoh seeder memakai path "images/..." yang ada di folder public, bukan storage
        $ruang = $this->buatRuang($pengawas, null, ['foto' => 'images/ruang-contoh.png']);
        Storage::disk('public')->put('images/ruang-contoh.png', 'contoh');

        $this->actingAs($pengawas->user)->put(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota' => 5,
            'foto'  => UploadedFile::fake()->image('baru.png', 300, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertExists('images/ruang-contoh.png');
    }

    public function test_tag_bisa_dikosongkan_semua(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['jenis_pekerjaan' => ['Instal OS', 'Cek Jaringan']]);
        $this->actingAs($pengawas->user);

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota'           => 5,
            'jenis_pekerjaan' => [],
        ])->assertOk();

        $this->assertSame([], $ruang->fresh()->jenis_pekerjaan);
    }

    public function test_tag_ganda_kosong_dan_panjang_ditolak_atau_dirapikan(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->actingAs($pengawas->user);

        // Tag ganda dan spasi tepi dirapikan server
        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota'           => 5,
            'jenis_pekerjaan' => ['  Instal OS  ', 'Instal OS', ''],
        ])->assertOk();
        $this->assertSame(['Instal OS'], $ruang->fresh()->jenis_pekerjaan);

        // Tag lebih dari 50 karakter ditolak
        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota'           => 5,
            'jenis_pekerjaan' => [str_repeat('a', 51)],
        ])->assertStatus(422)->assertJsonValidationErrors('jenis_pekerjaan.0');
    }

    public function test_foto_bukan_gambar_atau_terlalu_besar_ditolak(): void
    {
        Storage::fake('public');
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->actingAs($pengawas->user);

        // Bukan gambar
        $this->put(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota' => 5,
            'foto'  => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('foto');

        // Lebih dari 3 MB
        $this->put(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota' => 5,
            'foto'  => UploadedFile::fake()->image('besar.png')->size(4000),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('foto');
    }

    public function test_log_mencatat_nilai_lama_dan_baru(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 3, 'status_tersedia' => false]);
        $this->actingAs($pengawas->user);

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), ['kuota' => 9])->assertOk();

        $log = \App\Models\LogAktivitas::where('aksi', 'ruang_ubah')->latest('id')->first();
        $this->assertSame(3, $log->nilai_lama['kuota']);
        $this->assertSame(9, $log->nilai_baru['kuota']);

        $this->patchJson(route('pengawas.lokasi.status', $ruang->id), ['tersedia' => true])->assertOk();

        $log = \App\Models\LogAktivitas::where('aksi', 'sesi_buka')->latest('id')->first();
        $this->assertSame($ruang->id, $log->nilai_baru['ruang_id']);
        $this->assertSame(9, $log->nilai_baru['kuota']); // kuota ruang terbaru dipakai bila tidak dikirim
    }

    public function test_ruang_tidak_ada_menghasilkan_404(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->actingAs($pengawas->user);

        $this->putJson(route('pengawas.lokasi.ubah', 999999), ['kuota' => 5])->assertNotFound();
        $this->patchJson(route('pengawas.lokasi.status', 999999), ['tersedia' => true])->assertNotFound();
    }

    public function test_input_tag_aneh_menghasilkan_422_bukan_500(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->actingAs($pengawas->user);

        // Larik bersarang: tidak boleh memicu "array to string conversion" (500)
        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), [
            'kuota'           => 5,
            'jenis_pekerjaan' => [['x']],
        ])->assertStatus(422);
    }

    public function test_admin_bisa_mengelola_operasional_ruang(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 5]);
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin);

        $this->get(route('admin.ruang.operasional'))
            ->assertOk()
            ->assertSee('Operasional Ruang')
            ->assertSee($ruang->nama_ruang);

        $this->putJson(route('pengawas.lokasi.ubah', $ruang->id), [
            'jenis_pekerjaan' => ['Instal OS'],
            'deskripsi' => 'Dikelola admin.',
            'kuota' => 7,
        ])->assertOk();

        $this->patchJson(route('pengawas.lokasi.status', $ruang->id), [
            'tersedia' => true,
            'kuota' => 7,
        ])->assertOk();

        $this->assertTrue($ruang->fresh()->status_tersedia);
        $this->assertSame(7, (int) $ruang->fresh()->kuota);
    }
}
