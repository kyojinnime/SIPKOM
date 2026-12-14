<?php

namespace Tests\Feature;

use App\Models\Kompen;
use App\Models\KompenBukti;
use App\Models\PengajuanKompen;
use App\Services\KompenHitung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** W5 Realisasi jam: catat, ubah, hapus, bukti, dan otorisasi (T3, T4, T8). */
class RealisasiTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function siapkan(int $jamWajib = 16): array
    {
        Storage::fake('local');

        $periode = $this->buatPeriode('2025/2026', 'genap');
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, $jamWajib, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 5]);

        // Realisasi baru wajib menempel ke pengajuan yang sudah diterima
        $this->buatPengajuan($mhs, $ruang, null, PengajuanKompen::DITERIMA);

        return [$mhs, $pengawas, $ruang, $periode];
    }

    private function dataRealisasi($mhs, $ruang, int $jam, array $tambahan = []): array
    {
        return array_merge([
            'pengajuan_id' => PengajuanKompen::where('mahasiswa_id', $mhs->id)
                ->where('ruang_id', $ruang->id)->where('status', PengajuanKompen::DITERIMA)->firstOrFail()->id,
            'mahasiswa_id' => $mhs->id,
            'ruang_id' => $ruang->id,
            'tanggal' => now()->toDateString(),
            'jam_kredit' => $jam,
            'kegiatan' => 'Instal ulang sistem operasi',
            'bukti' => [
                UploadedFile::fake()->image('bukti1.jpg', 300, 200),
                UploadedFile::fake()->image('bukti2.png', 300, 200),
            ],
        ], $tambahan);
    }

    public function test_catat_realisasi_mengurangi_sisa_dan_menyimpan_bukti(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan(16);
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 4),
            ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('pesan', 'Realisasi dicatat.');

        $baris = Kompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->assertSame('selesai', $baris->status);
        $this->assertNotNull($baris->divalidasi_pada);
        $this->assertSame($pengawas->id, (int) $baris->divalidasi_oleh);
        $this->assertSame($pengawas->user_id, (int) $baris->dicatat_oleh);
        $this->assertNotNull($baris->kelompok_id);
        $this->assertSame(4, (int) $baris->jumlah_jam_pelaksanaan);

        $this->assertSame(12, KompenHitung::ringkasan($mhs)['sisa']);
        $this->assertSame(2, KompenBukti::where('kelompok_id', $baris->kelompok_id)->count());

        foreach (KompenBukti::where('kelompok_id', $baris->kelompok_id)->get() as $b) {
            Storage::disk('local')->assertExists($b->jalur);
        }

        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'realisasi_tambah']);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $mhs->user_id, 'jenis' => 'realisasi']);
    }

    public function test_jam_melebihi_sisa_ditolak(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan(10);
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 11),
            ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jam_kredit');

        $this->assertSame(0, Kompen::count());
    }

    public function test_bukti_kosong_ditolak(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2, [
            'bukti' => [],
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('bukti');
    }

    public function test_satu_bukti_cukup(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2, [
            'bukti' => [UploadedFile::fake()->image('satu.jpg')],
        ]), ['Accept' => 'application/json'])->assertStatus(201);

        $baris = Kompen::firstOrFail();
        $this->assertSame(1, KompenBukti::where('kelompok_id', $baris->kelompok_id)->count());
    }

    public function test_bukti_bukan_gambar_ditolak(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2, [
            'bukti' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
            ],
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('bukti.1');

        $this->assertSame(0, Kompen::count());
    }

    public function test_bukti_lebih_dari_tiga_mb_ditolak(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2, [
            'bukti' => [
                UploadedFile::fake()->image('kecil.jpg'),
                UploadedFile::fake()->image('besar.jpg')->size(3073),
            ],
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('bukti.1');

        $this->assertSame(0, Kompen::count());
    }

    public function test_bukti_lebih_dari_empat_ditolak(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2, [
            'bukti' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
                UploadedFile::fake()->image('c.jpg'),
                UploadedFile::fake()->image('d.jpg'),
                UploadedFile::fake()->image('e.jpg'),
            ],
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('bukti');

        $this->assertSame(0, Kompen::count());
    }

    public function test_pengajuan_belum_diterima_tidak_bisa_direalisasi(): void
    {
        Storage::fake('local');
        $periode = $this->buatPeriode('2025/2026', 'genap');
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $pengajuan = $this->buatPengajuan($mhs, $ruang); // status menunggu

        $this->actingAs($pengawas->user)->post(route('pengawas.realisasi.catat'), [
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mhs->id,
            'ruang_id' => $ruang->id,
            'tanggal' => now()->toDateString(),
            'jam_kredit' => 2,
            'bukti' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
            ],
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('pengajuan_id');

        $this->assertSame(0, Kompen::count());
    }

    public function test_ruang_pengawas_lain_ditolak(): void
    {
        [$mhs, , $ruang] = $this->siapkan();
        $lain = $this->buatPengawas('Lain', 'lain');
        $this->actingAs($lain->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2),
            ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_ubah_menghitung_ulang_sisa(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan(16);
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 4),
            ['Accept' => 'application/json'])->assertStatus(201);

        $kelompok = Kompen::firstOrFail()->kelompok_id;

        // Ubah tanpa foto baru: total bukti tetap 2
        $this->put(route('pengawas.realisasi.ubah', $kelompok), $this->dataRealisasi($mhs, $ruang, 6, [
            'bukti' => [],
        ]), ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(10, KompenHitung::ringkasan($mhs)['sisa']);
        $this->assertSame(1, Kompen::where('kelompok_id', $kelompok)->count());
        $this->assertSame(6, (int) Kompen::firstOrFail()->jumlah_jam_pelaksanaan);
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'realisasi_ubah']);
    }

    public function test_ubah_tidak_boleh_memindah_realisasi_ke_ruang_lain(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan(16);
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 4),
            ['Accept' => 'application/json'])->assertStatus(201);

        $kelompok = Kompen::firstOrFail()->kelompok_id;
        $lain = $this->buatPengawas('Lain', 'lain');
        $ruangLain = $this->buatRuang($lain, null, ['nama_ruang' => 'Lab Lain']);

        $this->put(route('pengawas.realisasi.ubah', $kelompok), $this->dataRealisasi($mhs, $ruang, 4, [
            'pengajuan_id' => null,
            'ruang_id' => $ruangLain->id,
            'bukti' => [],
        ]), ['Accept' => 'application/json'])->assertForbidden();

        $baris = Kompen::where('kelompok_id', $kelompok)->firstOrFail();
        $this->assertSame((int) $mhs->id, (int) $baris->mahasiswa_id);
        $this->assertSame((int) $ruang->id, (int) $baris->ruang_id);
        $this->assertSame(4, (int) $baris->jumlah_jam_pelaksanaan);
    }

    public function test_ubah_tidak_boleh_memindah_realisasi_ke_mahasiswa_lain(): void
    {
        [$mhs, $pengawas, $ruang, $periode] = $this->siapkan(16);
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 4),
            ['Accept' => 'application/json'])->assertStatus(201);

        $kelompok = Kompen::firstOrFail()->kelompok_id;
        $mhsLain = $this->buatMahasiswa($mhs->kelas, '6304240002', 'Mahasiswa Dua', $periode, 16, true);

        $this->put(route('pengawas.realisasi.ubah', $kelompok), $this->dataRealisasi($mhs, $ruang, 4, [
            'pengajuan_id' => null,
            'mahasiswa_id' => $mhsLain->id,
            'bukti' => [],
        ]), ['Accept' => 'application/json'])->assertForbidden();

        $baris = Kompen::where('kelompok_id', $kelompok)->firstOrFail();
        $this->assertSame((int) $mhs->id, (int) $baris->mahasiswa_id);
        $this->assertSame((int) $ruang->id, (int) $baris->ruang_id);
        $this->assertSame(4, (int) $baris->jumlah_jam_pelaksanaan);
    }

    public function test_hapus_mengembalikan_sisa_dan_soft_delete(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan(16);
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 4),
            ['Accept' => 'application/json'])->assertStatus(201);

        $kelompok = Kompen::firstOrFail()->kelompok_id;

        $this->deleteJson(route('pengawas.realisasi.hapus', $kelompok))->assertOk();

        $this->assertSame(16, KompenHitung::ringkasan($mhs)['sisa']);
        $this->assertSame(0, Kompen::count());
        $this->assertSame(1, Kompen::withTrashed()->count());
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'realisasi_hapus']);
    }

    public function test_sisa_nol_menandai_selesai_dan_menotifikasi_dosen_wali(): void
    {
        Storage::fake('local');

        $periode = $this->buatPeriode('2025/2026', 'genap', true);
        $dosen = $this->buatDosen('Dosen Wali', 'dosen_uji');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 4, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->buatPengajuan($mhs, $ruang, null, PengajuanKompen::DITERIMA);
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 4),
            ['Accept' => 'application/json'])->assertStatus(201);

        $this->assertSame(0, KompenHitung::ringkasan($mhs)['sisa']);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $mhs->user_id, 'jenis' => 'selesai']);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $dosen->user_id, 'jenis' => 'selesai']);
    }

    public function test_ubah_tidak_boleh_menyisakan_tanpa_bukti(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2),
            ['Accept' => 'application/json'])->assertStatus(201);

        $kelompok = Kompen::firstOrFail()->kelompok_id;
        $ids = KompenBukti::where('kelompok_id', $kelompok)->pluck('id')->all();

        $this->put(route('pengawas.realisasi.ubah', $kelompok), $this->dataRealisasi($mhs, $ruang, 2, [
            'bukti' => [],
            'hapus_bukti' => $ids,
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('bukti');

        $this->assertSame(2, KompenBukti::where('kelompok_id', $kelompok)->count());
    }

    public function test_admin_bisa_mencatat_realisasi(): void
    {
        [$mhs, , $ruang] = $this->siapkan();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2),
            ['Accept' => 'application/json'])->assertStatus(201);

        $baris = Kompen::firstOrFail();
        $this->assertSame($admin->id, (int) $baris->dicatat_oleh);
        $this->assertNull($baris->divalidasi_oleh);
        $this->assertNotNull($baris->divalidasi_pada);
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'realisasi_tambah']);

        $kelompok = $baris->kelompok_id;

        $this->put(route('pengawas.realisasi.ubah', $kelompok), $this->dataRealisasi($mhs, $ruang, 4, [
            'bukti' => [],
        ]), ['Accept' => 'application/json'])->assertOk();

        $this->delete(route('pengawas.realisasi.hapus', $kelompok), [], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertSoftDeleted('kompen', ['kelompok_id' => $kelompok]);
    }

    public function test_bukti_hanya_untuk_yang_berhak(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $this->actingAs($pengawas->user);

        $this->post(route('pengawas.realisasi.catat'), $this->dataRealisasi($mhs, $ruang, 2),
            ['Accept' => 'application/json'])->assertStatus(201);

        $bukti = KompenBukti::firstOrFail();

        $this->actingAs($pengawas->user)->get(route('pengawas.bukti', $bukti->id))->assertOk();
        $this->actingAs($mhs->user)->get(route('pengawas.bukti', $bukti->id))->assertOk();

        $lain = $this->buatPengawas('Lain', 'lain');
        $this->actingAs($lain->user)->get(route('pengawas.bukti', $bukti->id))->assertForbidden();
    }

    /** Input array tidak boleh masuk ke policy bertipe Ruang dan memicu 500. */
    public function test_ruang_id_array_ditolak_422_bukan_500(): void
    {
        [$mhs, $pengawas, $ruang] = $this->siapkan();
        $data = $this->dataRealisasi($mhs, $ruang, 2);
        $data['ruang_id'] = [$ruang->id];

        $this->actingAs($pengawas->user)
            ->postJson(route('pengawas.realisasi.catat'), $data)
            ->assertStatus(422);
    }
}
