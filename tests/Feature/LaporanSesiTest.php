<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\PengajuanKompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Laporan PDF per sesi buka kompen (pengawas). */
class LaporanSesiTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function siapkan(): array
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Sesi']);
        $sesi = $this->buatSesi($ruang, $pengawas->user, 4);
        $pengajuan = $this->buatPengajuan($mhs, $ruang, $sesi, PengajuanKompen::DITERIMA);

        return [$periode, $mhs, $pengawas, $ruang, $sesi, $pengajuan];
    }

    private function realisasiDariPengajuan($mhs, $ruang, $periode, $pengajuan, int $jam): Kompen
    {
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)
            ->where('periode_id', $periode->id)->firstOrFail();

        Schema::disableForeignKeyConstraints();
        $kompen = Kompen::forceCreate([
            'jumlah_kompen_id' => $baris->id,
            'mahasiswa_id' => $mhs->id,
            'ruang_id' => $ruang->id,
            'pengajuan_id' => $pengajuan->id,
            'status' => 'selesai',
            'tgl_kompen' => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => $jam,
            'divalidasi_pada' => now(),
            'kelompok_id' => 'kelompok-sesi',
            'kegiatan' => 'Instal OS',
        ]);
        Schema::enableForeignKeyConstraints();

        return $kompen;
    }

    public function test_pdf_sesi_terunduh_untuk_ruang_yang_dipegang(): void
    {
        [$periode, $mhs, $pengawas, $ruang, $sesi, $pengajuan] = $this->siapkan();
        $this->realisasiDariPengajuan($mhs, $ruang, $periode, $pengajuan, 3);

        $res = $this->actingAs($pengawas->user)->get(route('pengawas.laporan.sesi', $sesi->id));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $res->assertDownload();
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
    }

    public function test_sesi_tanpa_realisasi_tetap_menghasilkan_pdf(): void
    {
        [, , $pengawas, , $sesi] = $this->siapkan();

        $res = $this->actingAs($pengawas->user)->get(route('pengawas.laporan.sesi', $sesi->id));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
    }

    public function test_pengawas_ruang_lain_ditolak(): void
    {
        [, , , , $sesi] = $this->siapkan();
        $lain = $this->buatPengawas('Lain', 'lain');

        $this->actingAs($lain->user)->get(route('pengawas.laporan.sesi', $sesi->id))
            ->assertForbidden();
    }

    public function test_admin_boleh_mengunduh_sesi_mana_pun(): void
    {
        [, , , , $sesi] = $this->siapkan();
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)->get(route('pengawas.laporan.sesi', $sesi->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_mahasiswa_tidak_bisa_mengunduh_laporan_sesi(): void
    {
        [, $mhs, , , $sesi] = $this->siapkan();

        $this->actingAs($mhs->user)->get(route('pengawas.laporan.sesi', $sesi->id))
            ->assertForbidden();
    }

    public function test_riwayat_sesi_tampil_di_lokasi_saya(): void
    {
        [, , $pengawas, $ruang, $sesi] = $this->siapkan();

        // Tombol laporan sesi sengaja disembunyikan sementara; riwayat sesi tetap tampil.
        $this->actingAs($pengawas->user)->get(route('pengawas.lokasi'))
            ->assertOk()
            ->assertSee('Riwayat sesi buka kompen')
            ->assertSee($ruang->nama_ruang)
            ->assertDontSee(route('pengawas.laporan.sesi.pratinjau', $sesi->id));
    }

    public function test_riwayat_sesi_juga_tampil_di_halaman_laporan(): void
    {
        [, , $pengawas, , $sesi] = $this->siapkan();

        $this->actingAs($pengawas->user)->get(route('pengawas.laporan'))
            ->assertOk()
            ->assertSee('Laporan per sesi buka kompen')
            ->assertSee(route('pengawas.laporan.sesi.pratinjau', $sesi->id));
    }

    public function test_laporan_sesi_dibuka_lewat_pratinjau(): void
    {
        [, , $pengawas, , $sesi] = $this->siapkan();

        // Halaman pratinjau memuat dokumen asli (mode tampil) dan menautkan berkas unduhan
        $this->actingAs($pengawas->user)
            ->get(route('pengawas.laporan.sesi.pratinjau', $sesi->id))
            ->assertOk()
            ->assertSee('Pratinjau Laporan Sesi')
            ->assertSee('pratinjau=1', false)
            ->assertSee(route('pengawas.laporan.sesi', $sesi->id), false);

        // Mode tampil berisi berkas yang sama, hanya disposisinya inline
        $inline = $this->actingAs($pengawas->user)
            ->get(route('pengawas.laporan.sesi', $sesi->id).'?pratinjau=1');
        $inline->assertOk();
        $this->assertStringContainsString('inline', $inline->headers->get('content-disposition'));
    }

    public function test_sesi_pengawas_lain_tidak_tampil_di_laporan(): void
    {
        [, , , , $sesi] = $this->siapkan();
        $lain = $this->buatPengawas('Lain', 'lain');
        $this->buatRuang($lain, null, ['nama_ruang' => 'Lab Lain']);

        $this->actingAs($lain->user)->get(route('pengawas.laporan'))
            ->assertOk()
            ->assertDontSee(route('pengawas.laporan.sesi.pratinjau', $sesi->id));
    }
}
