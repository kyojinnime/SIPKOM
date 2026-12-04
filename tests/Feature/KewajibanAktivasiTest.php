<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\PenugasanDosenWali;
use App\Models\User;
use App\Services\KompenHitung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Perbaikan hasil UAT 24 November:
 * - kewajiban yang diaktifkan kembali dihitung dari 0 (jam lama tidak menghabiskan jam baru);
 * - mahasiswa yang belum pernah diimpor bisa ditambahkan manual beserta akunnya.
 */
class KewajibanAktivasiTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_aktivasi_ulang_tidak_menghitung_realisasi_sebelumnya(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 8);   // 8 dari 16 jam terlaksana

        // Dosen membatalkan kewajiban, lalu mengaktifkannya kembali dengan 8 jam
        $baris->update(['dibatalkan_pada' => now(), 'alasan_batal' => 'Salah input']);
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => $mhs->id,
            'periode_id'   => $periode->id,
            'jumlah_jam'   => 8,
        ])->assertOk();

        $baris->refresh();
        $this->assertSame(8, (int) $baris->jumlah_jam);
        $this->assertNotNull($baris->mulai_dihitung_id);

        // 8 jam lama tidak boleh dihitung: sisa tetap 8, bukan 0
        $ring = KompenHitung::ringkasan($mhs->id);
        $this->assertSame(0, $ring['terlaksana']);
        $this->assertSame(8, $ring['sisa']);
    }

    public function test_realisasi_baru_setelah_aktivasi_ulang_tetap_dihitung(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 8);

        $baris->update(['dibatalkan_pada' => now(), 'alasan_batal' => 'Salah input']);
        $this->actingAs($dosen->user);
        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => $mhs->id,
            'periode_id'   => $periode->id,
            'jumlah_jam'   => 8,
        ])->assertOk();

        // Realisasi baru setelah aktivasi ulang dihitung penuh
        $baris->refresh();
        $this->buatRealisasi($baris, 3);

        $ring = KompenHitung::ringkasan($mhs->id);
        $this->assertSame(3, $ring['terlaksana']);
        $this->assertSame(5, $ring['sisa']);
    }

    public function test_mahasiswa_belum_terdaftar_bisa_ditambah_beserta_akun(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id'   => '',
            'nim'            => '6304249999',
            'nama_mahasiswa' => 'Mahasiswa Baru',
            'kelas_id'       => $kelas->id,
            'periode_id'     => $periode->id,
            'jumlah_jam'     => 16,
        ])->assertCreated();

        $mhs = Mahasiswa::where('nim', '6304249999')->firstOrFail();
        $this->assertSame('Mahasiswa Baru', $mhs->nama_mahasiswa);
        $this->assertNotNull($mhs->user_id);
        $this->assertSame('mahasiswa', $mhs->user->role);
        $this->assertSame('6304249999', $mhs->user->username);
        $this->assertSame(16, (int) JumlahKompen::where('mahasiswa_id', $mhs->id)->value('jumlah_jam'));
    }

    public function test_mahasiswa_baru_wajib_nim_dan_nama(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id' => '',
            'periode_id'   => $periode->id,
            'jumlah_jam'   => 16,
        ])->assertStatus(422)->assertJsonValidationErrors(['nim', 'nama_mahasiswa', 'kelas_id']);
    }

    public function test_nim_yang_sudah_ada_tidak_bisa_dibuat_ulang(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $this->buatMahasiswa($kelas, '6304240001', 'Sudah Ada');
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id'   => '',
            'nim'            => '6304240001',
            'nama_mahasiswa' => 'Duplikat',
            'kelas_id'       => $kelas->id,
            'periode_id'     => $periode->id,
            'jumlah_jam'     => 16,
        ])->assertStatus(422)->assertJsonValidationErrors('nim');

        $this->assertSame(1, Mahasiswa::where('nim', '6304240001')->count());
    }

    public function test_dosen_tidak_bisa_menambah_mahasiswa_baru_ke_kelas_lain(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $this->buatKelas($periode, $dosen, 'C');
        $lain = $this->buatKelas($periode, null, 'A');
        $this->actingAs($dosen->user);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id'   => '',
            'nim'            => '6304249999',
            'nama_mahasiswa' => 'Mahasiswa Baru',
            'kelas_id'       => $lain->id,
            'periode_id'     => $periode->id,
            'jumlah_jam'     => 16,
        ])->assertStatus(422)->assertJsonValidationErrors('kelas_id');
    }

    public function test_admin_bisa_menambah_mahasiswa_baru_ke_kelas_mana_pun(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $kelas = $this->buatKelas($periode, null);
        $this->actingAs($admin);

        $this->postJson(route('kompen.kewajiban.simpan'), [
            'mahasiswa_id'   => '',
            'nim'            => '6304249998',
            'nama_mahasiswa' => 'Mahasiswa Baru',
            'kelas_id'       => $kelas->id,
            'periode_id'     => $periode->id,
            'jumlah_jam'     => 8,
        ])->assertCreated();
    }

    public function test_method_aktivasi_ulang_mengisi_marker_dan_mengabaikan_realisasi_lama(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $realisasiLama = $this->buatRealisasi($baris, 8);

        $baris->update([
            'dibatalkan_pada' => now(),
            'alasan_batal' => 'Salah input',
        ]);

        // Method yang dipakai jalur manual dan import.
        $baris->fresh()->aktifkanKembali(8, null);
        $baris->refresh();

        $this->assertSame((int) $realisasiLama->id, (int) $baris->mulai_dihitung_id);
        $this->assertNull($baris->dibatalkan_pada);

        $ring = KompenHitung::ringkasan($mhs->id);
        $this->assertSame(0, $ring['terlaksana']);
        $this->assertSame(8, $ring['sisa']);

        // Realisasi setelah aktivasi tetap dihitung.
        $this->buatRealisasi($baris, 3);
        $ring = KompenHitung::ringkasan($mhs->id);
        $this->assertSame(3, $ring['terlaksana']);
        $this->assertSame(5, $ring['sisa']);
    }
}
