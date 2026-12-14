<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Tambah dan hapus kewajiban kompensasi manual (Data Kompen). */
class KewajibanManualTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_dosen_menambah_kewajiban_mahasiswa_kelasnya(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu');
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => $mhs->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 16,
            'keterangan' => 'SP II',
        ])->assertCreated();

        $this->assertDatabaseHas('jumlah_kompen', [
            'mahasiswa_id' => $mhs->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 16,
            'keterangan' => 'SP II',
        ]);
    }

    public function test_mahasiswa_luar_cakupan_ditolak(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $this->buatKelas($periode, $dosen, 'C');
        $lain = $this->buatKelas($periode, null, 'A');
        $mhs = $this->buatMahasiswa($lain, '6304230001', 'Mahasiswa Lain');
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => $mhs->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 16,
        ])->assertStatus(422)->assertJsonValidationErrors('mahasiswa_id');
    }

    public function test_duplikat_periode_ditolak(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 8);
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => $mhs->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 16,
        ])->assertStatus(422)->assertJsonValidationErrors('mahasiswa_id');
    }

    public function test_nim_yang_sudah_dipakai_akun_lain_ditolak(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_nim');
        $kelas = $this->buatKelas($periode, null);

        // Username akun non-mahasiswa tidak boleh bentrok dengan NIM mahasiswa baru
        $this->buatAkun('dosen_wali', '6304240009');

        $this->actingAs($admin)->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => '',
            'nim' => '6304240009',
            'nama_mahasiswa' => 'Mahasiswa Baru',
            'kelas_id' => $kelas->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 8,
        ])->assertStatus(422)->assertJsonValidationErrors('nim');

        $this->assertDatabaseMissing('mahasiswa', ['nim' => '6304240009']);
    }

    public function test_kewajiban_yang_dibatalkan_diaktifkan_kembali(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 8);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $baris->update(['dibatalkan_pada' => now(), 'alasan_batal' => 'Salah input']);
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => $mhs->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 16,
        ])->assertOk();

        $baris->refresh();
        $this->assertSame(16, (int) $baris->jumlah_jam);
        $this->assertNull($baris->dibatalkan_pada);
        $this->assertNull($baris->alasan_batal);
    }

    public function test_hapus_tanpa_realisasi_berhasil(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->actingAs($dosen->user);

        $this->deleteJson(route('kompen.kewajiban.hapus', $baris->id))->assertOk();

        $this->assertDatabaseMissing('jumlah_kompen', ['id' => $baris->id]);
    }

    public function test_hapus_ditolak_bila_sudah_ada_realisasi(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 4);
        $this->actingAs($dosen->user);

        $this->deleteJson(route('kompen.kewajiban.hapus', $baris->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tidak bisa dihapus: sudah ada realisasi. Gunakan Batalkan agar riwayatnya tetap tersimpan.');

        $this->assertDatabaseHas('jumlah_kompen', ['id' => $baris->id]);
    }

    public function test_admin_bisa_menambah_untuk_kelas_mana_pun(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu');
        $this->actingAs($admin);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => $mhs->id,
            'periode_id' => $periode->id,
            'jumlah_jam' => 32,
        ])->assertCreated();
    }

    public function test_hapus_banyak_melewati_baris_yang_sudah_ada_realisasi(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhsSatu = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);
        $mhsDua = $this->buatMahasiswa($kelas, '6304240002', 'Mahasiswa Dua', $periode, 8);
        $barisSatu = JumlahKompen::where('mahasiswa_id', $mhsSatu->id)->firstOrFail();
        $barisDua = JumlahKompen::where('mahasiswa_id', $mhsDua->id)->firstOrFail();
        $this->buatRealisasi($barisSatu, 4);
        $this->actingAs($dosen->user);

        $this->deleteJson(route('kompen.kewajiban.hapus.banyak'), ['id' => [$barisSatu->id, $barisDua->id]])
            ->assertOk()
            ->assertJsonPath('pesan', '1 kewajiban dihapus. 1 dilewati karena sudah ada realisasi atau di luar cakupan Anda.');

        $this->assertDatabaseHas('jumlah_kompen', ['id' => $barisSatu->id]);
        $this->assertDatabaseMissing('jumlah_kompen', ['id' => $barisDua->id]);
    }

    public function test_hapus_banyak_tanpa_yang_bisa_dihapus_ditolak(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 4);
        $this->actingAs($dosen->user);

        $this->deleteJson(route('kompen.kewajiban.hapus.banyak'), ['id' => [$baris->id]])
            ->assertStatus(422);

        $this->assertDatabaseHas('jumlah_kompen', ['id' => $baris->id]);
    }

    public function test_peran_lain_ditolak(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu');

        $pengawas = $this->buatPengawas('Pengawas', 'pengawas_uji');
        $this->actingAs($pengawas->user)
            ->postJson(route('kompen.kewajiban.simpan'), [
                'mahasiswa_id' => $mhs->id,
                'periode_id' => $periode->id,
                'jumlah_jam' => 16,
            ])->assertForbidden();

        $mahasiswa = $this->buatAkun('mahasiswa', '6304249999');
        $this->actingAs($mahasiswa)
            ->get(route('kompen.index'))
            ->assertForbidden();
    }
}
