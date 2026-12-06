<?php

namespace Tests\Feature;

use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Pratinjau laporan kompensasi (PDF): halaman tabel lebih dulu,
 * unduhan tetap tersedia dari halaman pratinjau dengan filter yang sama.
 */
class PratinjauUnduhanTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private Periode $periode;

    private User $admin;

    private DosenWali $eva;

    protected function setUp(): void
    {
        parent::setUp();

        $this->periode = $this->buatPeriode();
        $this->admin = $this->buatAkun('admin', 'admin_uji');
        $this->eva = $this->buatDosen('Eva Yumami', 'eva_uji');

        $kelasC = $this->buatKelas($this->periode, $this->eva, 'C', 2024);
        $this->buatMahasiswa($kelasC, '6304240001', 'ARSYAH KHAIRIZAL', $this->periode, 16);
        $selesai = $this->buatMahasiswa($kelasC, '6304240002', 'SUDAH SELESAI', $this->periode, 5);
        $this->buatRealisasi(JumlahKompen::where('mahasiswa_id', $selesai->id)->firstOrFail(), 5);
    }

    public function test_pratinjau_laporan_menampilkan_semua_mahasiswa_dan_dosen_wali(): void
    {
        $res = $this->actingAs($this->admin)
            ->get(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id]));

        $res->assertOk()
            ->assertSee('Pratinjau Laporan Kompensasi')
            ->assertSee('ARSYAH KHAIRIZAL')
            ->assertSee('SUDAH SELESAI')                            // laporan memuat yang selesai
            ->assertSee('DOSEN WALI')
            ->assertSee('Eva Yumami')
            ->assertDontSee('Semua Dosen Wali')                      // tanpa filter: baris keterangan tidak tampil
            ->assertSee('Unduh PDF')
            ->assertSee(route('kompen.laporan.perwalian', ['periode' => $this->periode->id]), false);
    }

    public function test_pratinjau_mengikuti_filter_kelas(): void
    {
        $kelasA = $this->buatKelas($this->periode, null, 'A', 2023);
        $this->buatMahasiswa($kelasA, '6304230003', 'ANDRI SAPUTRA', $this->periode, 8);
        $kelasC = Kelas::where('nama_kelas', 'C')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id, 'kelas' => $kelasC->id]))
            ->assertOk()
            ->assertSee('Kelas: 4C - D4 Rekayasa Perangkat Lunak')
            ->assertSee('ARSYAH KHAIRIZAL')
            ->assertDontSee('ANDRI SAPUTRA');
    }

    public function test_dosen_wali_hanya_melihat_kelasnya_di_pratinjau(): void
    {
        $kelasA = $this->buatKelas($this->periode, null, 'A', 2023);
        $this->buatMahasiswa($kelasA, '6304230003', 'ANDRI SAPUTRA', $this->periode, 8);

        $this->actingAs($this->eva->user)
            ->get(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id]))
            ->assertOk()
            ->assertSee('ARSYAH KHAIRIZAL')
            ->assertDontSee('ANDRI SAPUTRA');
    }

    public function test_peran_lain_ditolak(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        $this->actingAs($pengawas->user)
            ->get(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id]))
            ->assertForbidden();
    }

    public function test_tombol_data_kompen_menuju_pratinjau_laporan_dan_rekap_sudah_dihapus(): void
    {
        $res = $this->actingAs($this->admin)->get(route('kompen.index', ['periode' => $this->periode->id]));

        $res->assertOk()
            ->assertSee('Laporan Kompensasi')
            ->assertSee(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id]), false)
            ->assertDontSee('Rekap Sisa')
            ->assertDontSee('rekap-sisa');
    }

    public function test_alamat_rekap_sisa_lama_sudah_tidak_ada(): void
    {
        $this->actingAs($this->admin)->get('/data-kompen/rekap-sisa')->assertNotFound();
        $this->actingAs($this->admin)->get('/data-kompen/rekap-sisa/pratinjau')->assertNotFound();
    }

    public function test_pemantauan_dibuka_lewat_pratinjau_excel(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('kompen.pemantauan', ['periode' => $this->periode->id]))
            ->assertOk()
            ->assertSee(route('kompen.pemantauan.pratinjau', ['periode' => $this->periode->id]), false)
            ->getContent();

        // Tombol lama langsung mengunduh sudah tidak ada di halaman
        $this->assertStringNotContainsString(route('kompen.pemantauan.ekspor', ['periode' => $this->periode->id]), $html);

        $this->actingAs($this->admin)
            ->get(route('kompen.pemantauan.pratinjau', ['periode' => $this->periode->id]))
            ->assertOk()
            ->assertSee('Pratinjau Pemantauan Mahasiswa')
            ->assertSee('ARSYAH KHAIRIZAL')
            ->assertSee(route('kompen.pemantauan.ekspor', ['periode' => $this->periode->id]), false);
    }
}
