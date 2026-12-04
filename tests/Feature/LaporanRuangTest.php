<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\Mahasiswa;
use App\Models\Periode;
use App\Models\Ruang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** W6 Laporan PDF per ruang (T7.1). */
class LaporanRuangTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function realisasi(Mahasiswa $mhs, Ruang $ruang, Periode $periode, int $jam, bool $valid = true): void
    {
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)
            ->where('periode_id', $periode->id)->firstOrFail();

        Schema::disableForeignKeyConstraints();
        Kompen::forceCreate([
            'jumlah_kompen_id' => $baris->id,
            'mahasiswa_id' => $mhs->id,
            'ruang_id' => $ruang->id,
            'status' => 'selesai',
            'tgl_kompen' => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => $jam,
            'divalidasi_pada' => $valid ? now() : null,
            'kelompok_id' => 'kelompok-laporan',
            'kegiatan' => 'Instal OS',
        ]);
        Schema::enableForeignKeyConstraints();
    }

    public function test_halaman_filter_tampil_tanpa_pilihan(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Laporan']);

        $this->actingAs($pengawas->user)->get(route('pengawas.laporan'))
            ->assertOk()
            ->assertSee('Laporan per Ruang')
            ->assertSee('Lab Laporan');
    }

    public function test_pdf_terunduh_untuk_ruang_yang_dipegang(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        $this->realisasi($mhs, $ruang, $periode, 4);

        $res = $this->actingAs($pengawas->user)
            ->get(route('pengawas.laporan', ['ruang' => $ruang->id]));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $res->assertDownload();

        // Berkas PDF sungguhan, bukan halaman HTML kosong
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
    }

    public function test_ruang_pengawas_lain_ditolak(): void
    {
        $pemilik = $this->buatPengawas('Pemilik', 'pemilik');
        $lain = $this->buatPengawas('Lain', 'lain');
        $ruang = $this->buatRuang($pemilik);

        $this->actingAs($lain->user)
            ->get(route('pengawas.laporan', ['ruang' => $ruang->id]))
            ->assertForbidden();
    }

    public function test_data_kosong_kembali_dengan_pesan_bukan_pdf(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        // Kembali ke formulir dengan pilihan filter dipertahankan agar pengguna
        // tidak memilih ulang dan tahu filter mana yang kosong.
        $this->actingAs($pengawas->user)
            ->get(route('pengawas.laporan', ['ruang' => $ruang->id]))
            ->assertRedirect(route('pengawas.laporan', ['ruang' => $ruang->id]))
            ->assertSessionHas('galat');
    }

    public function test_baris_tidak_tervalidasi_tidak_masuk_laporan(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        // Status selesai tetapi belum divalidasi: tidak boleh dihitung sebagai laporan.
        $this->realisasi($mhs, $ruang, $periode, 4, false);

        $this->actingAs($pengawas->user)
            ->get(route('pengawas.laporan', ['ruang' => $ruang->id]))
            ->assertRedirect(route('pengawas.laporan', ['ruang' => $ruang->id]))
            ->assertSessionHas('galat');
    }

    public function test_admin_bisa_mengunduh_semua_ruang(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->realisasi($mhs, $ruang, $periode, 2);

        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)
            ->get(route('pengawas.laporan', ['ruang' => $ruang->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_laporan_dibuka_lewat_halaman_pratinjau(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $this->realisasi($mhs, $ruang, $periode, 4);

        // Form filter mengarah ke pratinjau, bukan langsung mengunduh
        $this->actingAs($pengawas->user)->get(route('pengawas.laporan'))
            ->assertOk()
            ->assertSee('action="'.route('pengawas.laporan.pratinjau').'"', false);

        // Halaman pratinjau memuat dokumen asli (mode tampil) dan menautkan berkas unduhan
        $this->actingAs($pengawas->user)
            ->get(route('pengawas.laporan.pratinjau', ['ruang' => $ruang->id]))
            ->assertOk()
            ->assertSee('Pratinjau Laporan per Ruang')
            ->assertSee('pratinjau=1', false)
            ->assertSee(route('pengawas.laporan', ['ruang' => $ruang->id]), false);

        // Mode tampil berisi berkas yang sama, hanya disposisinya inline
        $inline = $this->actingAs($pengawas->user)
            ->get(route('pengawas.laporan', ['ruang' => $ruang->id, 'pratinjau' => 1]));
        $inline->assertOk();
        $this->assertStringContainsString('inline', $inline->headers->get('content-disposition'));
    }

    public function test_pratinjau_ruang_pengawas_lain_ditolak(): void
    {
        $pemilik = $this->buatPengawas('Pemilik', 'pemilik');
        $lain = $this->buatPengawas('Lain', 'lain');
        $ruang = $this->buatRuang($pemilik);

        $this->actingAs($lain->user)
            ->get(route('pengawas.laporan.pratinjau', ['ruang' => $ruang->id]))
            ->assertForbidden();
    }
}
