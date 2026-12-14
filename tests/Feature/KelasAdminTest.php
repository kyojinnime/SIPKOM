<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\PenugasanDosenWali;
use App\Models\Prodi;
use App\Models\RiwayatImpor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Penghapusan kelas admin: relasi yang menahan harus menghasilkan 409, bukan 500. */
class KelasAdminTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    /**
     * Kelas tetap satu baris per angkatan; ganjil/genap hanya mengubah semester tampil.
     * Kelas angkatan tahun depan harus berstatus belum mulai, bukan dihitung aktif.
     */
    public function test_status_kelas_mengikuti_semester_ganjil_genap_dan_belum_mulai(): void
    {
        $ganjil = $this->buatPeriode('2026/2027', 'ganjil', true);
        $genap = $this->buatPeriode('2026/2027', 'genap', false);
        $d3 = 'D3 Teknik Informatika';

        $kelas = $this->buatKelas($ganjil, null, 'A', 2026, $d3);
        $this->assertSame(Kelas::STATUS_AKTIF, $kelas->statusPada($ganjil));
        $this->assertSame(Kelas::STATUS_AKTIF, $kelas->statusPada($genap));
        $this->assertSame(2, $kelas->semesterPada($genap));

        // Angkatan 2027 belum ada di 2026/2027 genap, tetapi sudah menjadi semester 1 setahun kemudian
        $calon = $this->buatKelas($genap, null, 'B', 2027, $d3);
        $this->assertSame(Kelas::STATUS_BELUM, $calon->statusPada($genap));
        $this->assertTrue($calon->belumMulaiPada($genap));
        $this->assertSame(Kelas::STATUS_AKTIF, $calon->statusPada($this->buatPeriode('2027/2028', 'ganjil', false)));

        // D3 angkatan 2024: semester 8 pada 2027/2028 genap, melewati batas 6.
        // Nomor semester tampil memakai semester terakhir (6), bukan 8.
        $lulus = $this->buatKelas($genap, null, 'C', 2024, $d3);
        $genap2027 = $this->buatPeriode('2027/2028', 'genap', false);
        $this->assertSame(Kelas::STATUS_LULUS, $lulus->statusPada($genap2027));
        $this->assertSame(6, $lulus->semesterPada($genap2027));
    }

    public function test_kelas_tahun_depan_bisa_disiapkan_dan_tidak_dihitung_aktif(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $periode = $this->buatPeriode('2026/2027', 'genap', true);
        $prodi = Prodi::forceCreate(['nama_prodi' => 'D4 Rekayasa Perangkat Lunak']);

        $res = $this->actingAs($admin)->postJson(route('admin.kelas.store'), [
            'prodi_id' => $prodi->id,
            'angkatan' => 2027,
            'nama_kelas' => 'A',
            'dosen_wali_id' => null,
        ])->assertStatus(201);

        $this->assertStringContainsString('data-status="belum"', (string) $res->json('daftar'));
        $this->assertStringContainsString('Belum mulai', (string) $res->json('daftar'));

        $this->actingAs($admin)->get(route('admin.kelas.index'))
            ->assertOk()
            ->assertViewHas('hitung', fn ($h) => $h['aktif'] === 0 && $h['belum'] === 1);
    }

    public function test_prodi_dan_angkatan_beriwayat_tidak_bisa_diubah(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $aktif = $this->buatPeriode('2025/2026', 'genap', true);
        $lain = $this->buatPeriode('2026/2027', 'ganjil', false);
        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');
        $kelas = $this->buatKelas($aktif, $dosen);

        // Riwayat dosen wali di periode lain: kelas sudah dipakai, identitasnya tidak boleh pindah.
        PenugasanDosenWali::forceCreate([
            'kelas_id' => $kelas->id,
            'periode_id' => $lain->id,
            'dosen_wali_id' => $dosen->id,
        ]);

        $this->actingAs($admin)->putJson(route('admin.kelas.update', $kelas->id), [
            'prodi_id' => $kelas->prodi_id,
            'angkatan' => 2025,
            'nama_kelas' => $kelas->nama_kelas,
            'dosen_wali_id' => $dosen->id,
        ])->assertStatus(409);

        $this->assertSame(2024, $kelas->fresh()->angkatan);
    }

    public function test_kelas_dengan_riwayat_impor_tidak_bisa_dihapus(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'A', 2024);

        RiwayatImpor::forceCreate([
            'user_id' => $admin->id,
            'kelas_id' => $kelas->id,
            'periode_id' => $periode->id,
            'nama_berkas' => 'laporan.pdf',
            'hash_berkas' => str_repeat('c', 64),
        ]);

        $this->actingAs($admin)
            ->deleteJson(route('admin.kelas.destroy', $kelas->id))
            ->assertStatus(409);

        $this->assertDatabaseHas('kelas', ['id' => $kelas->id]);
    }
}

