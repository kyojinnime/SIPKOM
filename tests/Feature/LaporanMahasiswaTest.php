<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Laporan riwayat kompensasi mahasiswa (lintas ruang) dan PDF-nya. */
class LaporanMahasiswaTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function siapkan(): array
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 32, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruangA = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab A']);
        $ruangB = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab B', 'kuota' => 3]);

        $this->realisasi($mhs, $ruangA, $periode, 4, '2026-01-10', 'Instal OS');
        $this->realisasi($mhs, $ruangB, $periode, 6, '2026-02-10', 'Crimping');

        return [$periode, $mhs, $pengawas, $ruangA, $ruangB];
    }

    private function realisasi($mhs, $ruang, $periode, int $jam, string $tanggal, string $kegiatan): Kompen
    {
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)
            ->where('periode_id', $periode->id)->firstOrFail();

        Schema::disableForeignKeyConstraints();
        $kompen = Kompen::forceCreate([
            'jumlah_kompen_id' => $baris->id,
            'mahasiswa_id' => $mhs->id,
            'ruang_id' => $ruang->id,
            'status' => 'selesai',
            'tgl_kompen' => $tanggal,
            'jumlah_jam_pelaksanaan' => $jam,
            'divalidasi_pada' => now(),
            'kelompok_id' => 'klp-'.$ruang->id.'-'.$jam,
            'kegiatan' => $kegiatan,
        ]);
        Schema::enableForeignKeyConstraints();

        return $kompen;
    }

    public function test_mahasiswa_melihat_riwayat_lintas_ruang(): void
    {
        [, $mhs] = $this->siapkan();

        $this->actingAs($mhs->user)->get(route('mahasiswa.laporan'))
            ->assertOk()
            ->assertSee('Laporan Kompensasi')
            ->assertSee('Lab A')
            ->assertSee('Lab B')
            ->assertSee('Instal OS')
            ->assertSee('Crimping')
            ->assertSee('10 jam');
    }

    public function test_pdf_terunduh(): void
    {
        [, $mhs] = $this->siapkan();

        $res = $this->actingAs($mhs->user)->get(route('mahasiswa.laporan.pdf'));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $res->assertDownload();
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
    }

    public function test_pdf_tetap_bisa_diunduh_walau_sisa_belum_nol(): void
    {
        [, $mhs] = $this->siapkan();

        // Wajib 32, baru 10 jam terlaksana
        $this->assertGreaterThan(0, Kompen::where('mahasiswa_id', $mhs->id)->count());

        $res = $this->actingAs($mhs->user)->get(route('mahasiswa.laporan.pdf'));
        $res->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
    }

    public function test_filter_tanggal_menyaring_baris(): void
    {
        [, $mhs] = $this->siapkan();

        $this->actingAs($mhs->user)->get(route('mahasiswa.laporan', ['dari' => '2026-02-01']))
            ->assertOk()
            ->assertSee('Crimping')
            ->assertDontSee('Instal OS');
    }

    public function test_hanya_data_dirinya_sendiri(): void
    {
        [, $mhs, $pengawas, $ruangA, $ruangB] = $this->siapkan();

        $lain = $this->buatMahasiswa($mhs->kelas, '6304240002', 'Mahasiswa Lain', null, 0, true);
        $periode = $this->buatPeriode('2026/2027', 'ganjil', false);
        JumlahKompen::forceCreate(['mahasiswa_id' => $lain->id, 'periode_id' => $periode->id, 'jumlah_jam' => 8]);
        $this->realisasi($lain, $ruangA, $periode, 2, '2026-03-01', 'Kegiatan Rahasia');

        $this->actingAs($mhs->user)->get(route('mahasiswa.laporan'))
            ->assertOk()
            ->assertDontSee('Kegiatan Rahasia')
            ->assertDontSee('Mahasiswa Lain');
    }

    public function test_role_lain_tidak_bisa_membuka_laporan_mahasiswa(): void
    {
        [, , $pengawas] = $this->siapkan();

        $this->actingAs($pengawas->user)->get(route('mahasiswa.laporan'))->assertForbidden();

        $dosen = $this->buatDosen('Dosen', 'dosen_uji');
        $this->actingAs($dosen->user)->get(route('mahasiswa.laporan.pdf'))->assertForbidden();
    }

    public function test_akun_tanpa_data_master_tampil_kosong(): void
    {
        $akun = $this->buatAkun('mahasiswa', '6304299999', 'Tanpa Data');

        $this->actingAs($akun)->get(route('mahasiswa.laporan'))
            ->assertOk()
            ->assertSee('Data mahasiswa untuk akun ini belum terdaftar');

        $this->actingAs($akun)->get(route('mahasiswa.laporan.pdf'))->assertNotFound();
    }

    public function test_tombol_unduh_memakai_form_kompensasi(): void
    {
        [, $mhs] = $this->siapkan();

        // Selama jam belum selesai, tombol Form Kompensasi tampil tapi nonaktif
        $this->actingAs($mhs->user)->get(route('mahasiswa.laporan'))
            ->assertOk()
            ->assertSee('Form Kompensasi')
            ->assertDontSee(route('mahasiswa.form.pratinjau'), false)
            ->assertDontSee(route('mahasiswa.laporan.pratinjau'), false);
    }

    public function test_tombol_form_kompensasi_aktif_setelah_selesai(): void
    {
        [$periode, $mhs] = $this->siapkan();

        // Lengkapi sisa jam agar status menjadi selesai
        JumlahKompen::where('mahasiswa_id', $mhs->id)
            ->where('periode_id', $periode->id)
            ->update(['jumlah_jam' => 10]);

        $this->actingAs($mhs->user)->get(route('mahasiswa.laporan'))
            ->assertOk()
            ->assertSee(route('mahasiswa.form.pratinjau'), false)
            ->assertDontSee(route('mahasiswa.laporan.pratinjau'), false);
    }

    public function test_pratinjau_laporan_lama_masih_bisa_dibuka_langsung(): void
    {
        [, $mhs] = $this->siapkan();

        // Halaman pratinjau laporan lama tidak lagi ditautkan, tetapi rutenya tetap ada
        $this->actingAs($mhs->user)
            ->get(route('mahasiswa.laporan.pratinjau', ['dari' => '2026-02-01']))
            ->assertOk()
            ->assertSee('Pratinjau Laporan Kompensasi')
            ->assertSee('pratinjau=1', false)
            ->assertSee(route('mahasiswa.laporan.pdf', ['dari' => '2026-02-01']), false);

        // Mode tampil berisi berkas yang sama, hanya disposisinya inline
        $inline = $this->actingAs($mhs->user)->get(route('mahasiswa.laporan.pdf', ['pratinjau' => 1]));
        $inline->assertOk();
        $this->assertStringContainsString('inline', $inline->headers->get('content-disposition'));
    }
}
