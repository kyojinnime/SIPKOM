<?php

namespace Tests\Feature;

use App\Models\Prodi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** CRUD program studi admin: hak akses, validasi, dan penjagaan relasi kelas. */
class ProdiAdminTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_selain_admin_tidak_bisa_mengubah_prodi(): void
    {
        $mahasiswa = $this->buatAkun('mahasiswa', '6304240001');

        $this->actingAs($mahasiswa)
            ->get(route('admin.prodi.index'))
            ->assertForbidden();

        $this->actingAs($mahasiswa)
            ->postJson(route('admin.prodi.store'), ['nama_prodi' => 'D3 Uji'])
            ->assertForbidden();
    }

    public function test_admin_bisa_menambah_mengubah_dan_menghapus_prodi(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)
            ->postJson(route('admin.prodi.store'), ['nama_prodi' => 'D3 Teknik Uji'])
            ->assertCreated()
            ->assertJsonPath('pesan', 'Program studi ditambahkan.');

        $prodi = Prodi::where('nama_prodi', 'D3 Teknik Uji')->firstOrFail();

        $this->actingAs($admin)
            ->putJson(route('admin.prodi.update', $prodi->id), ['nama_prodi' => 'D4 Teknik Uji'])
            ->assertOk();

        $this->assertDatabaseHas('prodi', ['id' => $prodi->id, 'nama_prodi' => 'D4 Teknik Uji']);

        $this->actingAs($admin)
            ->deleteJson(route('admin.prodi.destroy', $prodi->id))
            ->assertOk();

        $this->assertDatabaseMissing('prodi', ['id' => $prodi->id]);
    }

    public function test_nama_prodi_duplikat_ditolak(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        Prodi::forceCreate(['nama_prodi' => 'D3 Teknik Informatika']);

        $this->actingAs($admin)
            ->postJson(route('admin.prodi.store'), ['nama_prodi' => 'D3 Teknik Informatika'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nama_prodi');
    }

    public function test_nama_prodi_di_escape_sebelum_dikirim_ke_halaman(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $nama = '<img src=x onerror=alert(1)>';

        $res = $this->actingAs($admin)
            ->postJson(route('admin.prodi.store'), ['nama_prodi' => $nama])
            ->assertCreated();

        $html = $res->json('html');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img', $html);
    }

    public function test_prodi_yang_dipakai_kelas_tidak_bisa_dihapus(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'A', 2024, 'D3 Teknik Informatika');

        $this->actingAs($admin)
            ->deleteJson(route('admin.prodi.destroy', $kelas->prodi->id))
            ->assertStatus(409);

        $this->assertDatabaseHas('prodi', ['id' => $kelas->prodi_id]);
    }
}
