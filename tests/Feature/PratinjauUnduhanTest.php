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
 * Pratinjau rekap Excel dan laporan PDF: halaman tabel lebih dulu,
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

    public function test_pratinjau_rekap_menampilkan_tabel_dan_tautan_unduh(): void
    {
        $res = $this->actingAs($this->admin)
            ->get(route('kompen.rekap.pratinjau', ['periode' => $this->periode->id]));

        // Nama huruf besar dari SIAKAD dirapikan menjadi kapital awal kata (sama dengan berkas Excel)
        $res->assertOk()
            ->assertSee('Pratinjau Rekap Sisa')
            ->assertSee('Arsyah Khairizal')
            ->assertDontSee('Sudah Selesai')                       // sisa 0 tidak ikut rekap
            ->assertSee('Unduh Excel')
            ->assertSee(route('kompen.rekap', ['periode' => $this->periode->id]), false);
    }

    public function test_pratinjau_laporan_menampilkan_semua_mahasiswa(): void
    {
        $res = $this->actingAs($this->admin)
            ->get(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id]));

        $res->assertOk()
            ->assertSee('Pratinjau Laporan Perwalian')
            ->assertSee('ARSYAH KHAIRIZAL')
            ->assertSee('SUDAH SELESAI')                            // laporan memuat yang selesai
            ->assertSee('Unduh PDF')
            ->assertSee(route('kompen.laporan.perwalian', ['periode' => $this->periode->id]), false);
    }

    public function test_pratinjau_mengikuti_filter_kelas(): void
    {
        $kelasA = $this->buatKelas($this->periode, null, 'A', 2023);
        $this->buatMahasiswa($kelasA, '6304230003', 'ANDRI SAPUTRA', $this->periode, 8);
        $kelasC = Kelas::where('nama_kelas', 'C')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('kompen.rekap.pratinjau', ['periode' => $this->periode->id, 'kelas' => $kelasC->id]))
            ->assertOk()
            ->assertSee('Arsyah Khairizal')
            ->assertDontSee('Andri Saputra');
    }

    public function test_dosen_wali_hanya_melihat_kelasnya_di_pratinjau(): void
    {
        $kelasA = $this->buatKelas($this->periode, null, 'A', 2023);
        $this->buatMahasiswa($kelasA, '6304230003', 'ANDRI SAPUTRA', $this->periode, 8);

        $this->actingAs($this->eva->user)
            ->get(route('kompen.rekap.pratinjau', ['periode' => $this->periode->id]))
            ->assertOk()
            ->assertSee('Arsyah Khairizal')
            ->assertDontSee('Andri Saputra');
    }

    public function test_pratinjau_rekap_tanpa_sisa_kembali_dengan_pesan(): void
    {
        // Semua mahasiswa selesai: rekap kosong, kembali ke Data Kompen
        foreach (JumlahKompen::all() as $baris) {
            $this->buatRealisasi($baris, (int) $baris->jumlah_jam);
        }

        $this->actingAs($this->admin)
            ->get(route('kompen.rekap.pratinjau', ['periode' => $this->periode->id]))
            ->assertRedirect()
            ->assertSessionHasErrors('rekap');
    }

    public function test_peran_lain_ditolak(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        $this->actingAs($pengawas->user)
            ->get(route('kompen.rekap.pratinjau', ['periode' => $this->periode->id]))
            ->assertForbidden();

        $this->actingAs($pengawas->user)
            ->get(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id]))
            ->assertForbidden();
    }

    public function test_tombol_data_kompen_menuju_pratinjau_bukan_langsung_unduh(): void
    {
        $res = $this->actingAs($this->admin)->get(route('kompen.index', ['periode' => $this->periode->id]));

        $res->assertOk()
            ->assertSee(route('kompen.rekap.pratinjau', ['periode' => $this->periode->id]), false)
            ->assertSee(route('kompen.laporan.perwalian.pratinjau', ['periode' => $this->periode->id]), false);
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
